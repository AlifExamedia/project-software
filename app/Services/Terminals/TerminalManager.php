<?php

namespace App\Services\Terminals;

use App\Enums\TerminalStatus;
use App\Services\Herd\Project;
use App\Services\Shell\LoginShell;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Native\Desktop\Facades\ChildProcess;
use RuntimeException;
use Throwable;

/**
 * Runs commands for Herd projects as NativePHP child processes.
 *
 * Each terminal keeps three files in storage/app/terminals:
 *   {id}.json  what was run, where and when
 *   {id}.log   everything the command printed (stdout and stderr, in order)
 *   {id}.exit  the exit code, written once the command finishes
 *
 * Output goes to a file rather than through NativePHP's output events: those
 * arrive as separate HTTP requests, whose order isn't guaranteed. The NativePHP
 * runtime stops every child process when the app quits, so long-running
 * commands such as queue:work never outlive it.
 */
class TerminalManager
{
    /**
     * How long a new terminal counts as running before its process shows up.
     */
    private const int START_GRACE_SECONDS = 15;

    /**
     * The most output one read returns, and the tail shown when a terminal is first opened.
     */
    private const int MAX_READ_BYTES = 262144;

    /**
     * Writes all output to the log, then the exit code to its own file.
     * stdin is /dev/null, so a command that asks a question gets an answer
     * of "nothing" instead of waiting forever.
     *
     * A watchdog checks every second that the app is still this script's
     * parent. When the app is force quit or crashes, it can't stop its child
     * processes, and this script is handed to launchd (pid 1): the watchdog
     * then stops the command and everything it started, so a queue:work never
     * keeps running unseen. No exit code is written then, so the terminal
     * shows as stopped rather than finished.
     */
    private const string RUNNER_SCRIPT = <<<'SH'
        log="$1"; status_file="$2"; shift 2
        "$@" >>"$log" 2>&1 </dev/null &
        child=$!
        kill_tree() {
            for grandchild in $(/usr/bin/pgrep -P "$1"); do kill_tree "$grandchild"; done
            kill -TERM "$1" 2>/dev/null
        }
        (
            while kill -0 "$child" 2>/dev/null; do
                if [ "$(/bin/ps -o ppid= -p $$ | /usr/bin/tr -d ' ')" = "1" ]; then
                    kill_tree "$child"
                    exit 0
                fi
                /bin/sleep 1
            done
        ) &
        watchdog=$!
        wait "$child"
        code=$?
        kill "$watchdog" 2>/dev/null
        if [ "$(/bin/ps -o ppid= -p $$ | /usr/bin/tr -d ' ')" != "1" ]; then
            printf "%s" "$code" >"$status_file"
        fi
        SH;

    public function __construct(private LoginShell $shell) {}

    /**
     * @return array{id: string, project: string, label: string, command: string, startedAt: string, status: string, exitCode: int|null}
     */
    public function start(Project $project, string $label, string $command): array
    {
        $this->ensureDirectoryExists();

        $id = Str::lower((string) Str::ulid());

        $meta = [
            'id' => $id,
            'project' => $project->name,
            'label' => $label,
            'command' => $command,
            'cwd' => $project->path,
            'startedAt' => Carbon::now()->toIso8601String(),
            'stoppedByUser' => false,
            'session' => $this->sessionId(),
        ];

        File::put($this->metaPath($id), (string) json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        File::put($this->logPath($id), "\$ {$command}\n\n");

        try {
            ChildProcess::start(
                cmd: ['/bin/sh', '-c', self::RUNNER_SCRIPT, 'terminal', $this->logPath($id), $this->exitPath($id), ...$this->shell->command($command)],
                alias: $this->alias($id),
                cwd: $project->path,
            );
        } catch (Throwable $exception) {
            $this->deleteFiles($id);

            throw new RuntimeException('Could not start the command. Commands only run inside the desktop app (composer native:dev). '.$exception->getMessage(), previous: $exception);
        }

        return $this->present($meta, $this->runningAliases());
    }

    /**
     * @return list<array{id: string, project: string, label: string, command: string, startedAt: string, status: string, exitCode: int|null}>
     */
    public function all(): array
    {
        if (! File::isDirectory($this->directory())) {
            return [];
        }

        $runningAliases = $this->runningAliases();

        return array_values(collect(File::glob($this->directory().'/*.json'))
            ->map(fn (string $path): ?array => $this->readMeta(basename($path, '.json')))
            ->filter()
            ->sortBy('startedAt')
            ->map(fn (array $meta): array => $this->present($meta, $runningAliases))
            ->all());
    }

    /**
     * @return array{id: string, project: string, label: string, command: string, startedAt: string, status: string, exitCode: int|null}|null
     */
    public function find(string $id): ?array
    {
        $meta = $this->readMeta($id);

        return $meta === null ? null : $this->present($meta, $this->runningAliases());
    }

    /**
     * Output from a byte offset on. Without an offset it returns the end of
     * the log, so opening a long-running terminal doesn't load megabytes.
     *
     * @return array{output: string, offset: int, truncated: bool}
     */
    public function output(string $id, ?int $offset): array
    {
        $path = $this->logPath($id);
        $size = File::exists($path) ? (int) filesize($path) : 0;

        $truncated = false;

        if ($offset === null || $offset > $size) {
            $offset = max(0, $size - self::MAX_READ_BYTES);
            $truncated = $offset > 0;
        }

        $length = min(self::MAX_READ_BYTES, $size - $offset);

        if ($length <= 0) {
            return ['output' => '', 'offset' => $offset, 'truncated' => $truncated];
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return ['output' => '', 'offset' => $offset, 'truncated' => $truncated];
        }

        fseek($handle, $offset);
        $data = (string) fread($handle, $length);
        fclose($handle);

        // A read can stop in the middle of a multi-byte character. Leave those
        // bytes for the next read, so the JSON response stays valid UTF-8.
        $trimmed = 0;

        while ($trimmed < 3 && $data !== '' && ! mb_check_encoding($data, 'UTF-8')) {
            $data = substr($data, 0, -1);
            $trimmed++;
        }

        return [
            'output' => mb_scrub($data, 'UTF-8'),
            'offset' => $offset + strlen($data),
            'truncated' => $truncated,
        ];
    }

    public function stop(string $id): void
    {
        $meta = $this->readMeta($id);

        if ($meta === null) {
            return;
        }

        $meta['stoppedByUser'] = true;
        File::put($this->metaPath($id), (string) json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        ChildProcess::stop($this->alias($id));
    }

    /**
     * Stop every running terminal of a project.
     */
    public function stopProject(string $projectName): int
    {
        $running = collect($this->all())
            ->filter(fn (array $terminal): bool => $terminal['project'] === $projectName && $terminal['status'] === TerminalStatus::Running->value);

        $running->each(fn (array $terminal) => $this->stop($terminal['id']));

        return $running->count();
    }

    /**
     * Remove a finished terminal and its output.
     */
    public function forget(string $id): void
    {
        $terminal = $this->find($id);

        if ($terminal === null) {
            return;
        }

        if ($terminal['status'] === TerminalStatus::Running->value) {
            throw new RuntimeException('Stop the command before closing its terminal.');
        }

        $this->deleteFiles($id);
    }

    /**
     * @param  array{id: string, project: string, label: string, command: string, cwd: string, startedAt: string, stoppedByUser: bool, session: string|null}  $meta
     * @param  list<string>  $runningAliases
     * @return array{id: string, project: string, label: string, command: string, startedAt: string, status: string, exitCode: int|null}
     */
    private function present(array $meta, array $runningAliases): array
    {
        $exitCode = $this->exitCode($meta['id']);

        $status = match (true) {
            $exitCode !== null && $meta['stoppedByUser'] && $exitCode !== 0 => TerminalStatus::Stopped,
            $exitCode !== null => $exitCode === 0 ? TerminalStatus::Succeeded : TerminalStatus::Failed,
            in_array($this->alias($meta['id']), $runningAliases, true) => TerminalStatus::Running,
            $meta['stoppedByUser'] => TerminalStatus::Stopped,
            // Only a terminal of this app session can still be starting up: the
            // processes of an earlier session ended when that session did.
            $meta['session'] === $this->sessionId()
                && Carbon::parse($meta['startedAt'])->diffInSeconds(Carbon::now()) < self::START_GRACE_SECONDS => TerminalStatus::Running,
            default => TerminalStatus::Stopped,
        };

        return [
            'id' => $meta['id'],
            'project' => $meta['project'],
            'label' => $meta['label'],
            'command' => $meta['command'],
            'startedAt' => $meta['startedAt'],
            'status' => $status->value,
            'exitCode' => $exitCode,
        ];
    }

    /**
     * The aliases of the child processes the NativePHP runtime is running.
     *
     * @return list<string>
     */
    private function runningAliases(): array
    {
        try {
            return array_map('strval', array_keys(ChildProcess::all()));
        } catch (Throwable) {
            return [];
        }
    }

    private function exitCode(string $id): ?int
    {
        $path = $this->exitPath($id);

        if (! File::exists($path)) {
            return null;
        }

        $contents = trim(File::get($path));

        return is_numeric($contents) ? (int) $contents : null;
    }

    /**
     * @return array{id: string, project: string, label: string, command: string, cwd: string, startedAt: string, stoppedByUser: bool, session: string|null}|null
     */
    private function readMeta(string $id): ?array
    {
        if (! $this->isValidId($id) || ! File::exists($this->metaPath($id))) {
            return null;
        }

        $meta = json_decode(File::get($this->metaPath($id)), true);

        if (! is_array($meta) || ! isset($meta['id'], $meta['project'], $meta['label'], $meta['command'], $meta['cwd'], $meta['startedAt'])) {
            return null;
        }

        return [
            'id' => (string) $meta['id'],
            'project' => (string) $meta['project'],
            'label' => (string) $meta['label'],
            'command' => (string) $meta['command'],
            'cwd' => (string) $meta['cwd'],
            'startedAt' => (string) $meta['startedAt'],
            'stoppedByUser' => (bool) ($meta['stoppedByUser'] ?? false),
            'session' => isset($meta['session']) ? (string) $meta['session'] : null,
        ];
    }

    private function deleteFiles(string $id): void
    {
        File::delete([$this->metaPath($id), $this->logPath($id), $this->exitPath($id)]);
    }

    /**
     * Identifies this run of the app. NativePHP gives every launch a new random
     * secret; only a hash of it is stored.
     */
    private function sessionId(): string
    {
        return hash('sha256', 'terminal-session|'.config('nativephp-internal.secret'));
    }

    private function isValidId(string $id): bool
    {
        return preg_match('/^[0-9a-z]{26}$/', $id) === 1;
    }

    private function alias(string $id): string
    {
        return 'terminal-'.$id;
    }

    private function ensureDirectoryExists(): void
    {
        File::ensureDirectoryExists($this->directory());
    }

    private function directory(): string
    {
        return storage_path('app/terminals');
    }

    private function metaPath(string $id): string
    {
        return $this->directory()."/{$id}.json";
    }

    private function logPath(string $id): string
    {
        return $this->directory()."/{$id}.log";
    }

    private function exitPath(string $id): string
    {
        return $this->directory()."/{$id}.exit";
    }
}
