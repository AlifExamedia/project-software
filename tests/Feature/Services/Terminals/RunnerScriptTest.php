<?php

use App\Services\Terminals\TerminalManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process as SymfonyProcess;

/*
 * These tests run the terminal runner script with the real /bin/sh, through
 * Symfony's Process (Laravel's Process facade is faked for every test). The
 * commands are plain shell commands: nothing outside a temporary folder.
 */

function runnerScript(): string
{
    return (string) (new ReflectionClassConstant(TerminalManager::class, 'RUNNER_SCRIPT'))->getValue();
}

function runnerFolder(): string
{
    $folder = sys_get_temp_dir().'/launcher-runner-'.Str::random(12);
    File::ensureDirectoryExists($folder);
    register_shutdown_function(fn () => File::deleteDirectory($folder));

    return $folder;
}

function isProcessAlive(int $pid): bool
{
    return posix_kill($pid, 0);
}

test('it writes the output and the exit code of the command', function () {
    $folder = runnerFolder();

    $process = new SymfonyProcess(['/bin/sh', '-c', runnerScript(), 'terminal', "{$folder}/log", "{$folder}/exit", '/bin/sh', '-c', 'echo out; echo err >&2; exit 3']);
    $process->mustRun();

    expect(File::get("{$folder}/log"))->toBe("out\nerr\n")
        ->and(File::get("{$folder}/exit"))->toBe('3');
});

test('the command gets no keyboard input', function () {
    $folder = runnerFolder();

    $process = new SymfonyProcess(['/bin/sh', '-c', runnerScript(), 'terminal', "{$folder}/log", "{$folder}/exit", '/bin/sh', '-c', 'read answer; echo "got [$answer]"']);
    $process->setTimeout(10)->mustRun();

    expect(File::get("{$folder}/log"))->toBe("got []\n")
        ->and(File::get("{$folder}/exit"))->toBe('0');
});

test('it stops the command and its children when the app that started it is gone', function () {
    $folder = runnerFolder();

    // The outer shell starts the runner in the background and exits at once,
    // like the app being force quit: the runner is handed to launchd (pid 1).
    // The command starts a child of its own, as `herd php` does.
    $command = 'sleep 60 & echo "$!" > '.escapeshellarg("{$folder}/child.pid").'; wait';
    $launcher = new SymfonyProcess([
        '/bin/sh', '-c', '/bin/sh -c "$0" terminal "$1" "$2" /bin/sh -c "$3" >/dev/null 2>&1 & echo "$!"',
        runnerScript(), "{$folder}/log", "{$folder}/exit", $command,
    ]);
    $launcher->mustRun();
    $runnerPid = (int) trim($launcher->getOutput());

    $deadline = microtime(true) + 5;
    while (! File::exists("{$folder}/child.pid") && microtime(true) < $deadline) {
        usleep(50_000);
    }
    // The pid file proves the command started; the watchdog may already have
    // stopped it, as it notices the missing app within a second.
    $sleepPid = (int) trim(File::get("{$folder}/child.pid"));
    expect($sleepPid)->toBeGreaterThan(1);

    $deadline = microtime(true) + 6;
    while ((isProcessAlive($sleepPid) || isProcessAlive($runnerPid)) && microtime(true) < $deadline) {
        usleep(100_000);
    }

    expect(isProcessAlive($sleepPid))->toBeFalse('The command kept running after the app was gone.')
        ->and(isProcessAlive($runnerPid))->toBeFalse('The runner kept running after the app was gone.')
        ->and(File::exists("{$folder}/exit"))->toBeFalse('A stopped command must not look finished.');
});

test('a command still running while the app is alive is left alone', function () {
    $folder = runnerFolder();

    $process = new SymfonyProcess(['/bin/sh', '-c', runnerScript(), 'terminal', "{$folder}/log", "{$folder}/exit", '/bin/sh', '-c', 'sleep 2.5; echo finished']);
    $process->setTimeout(10)->mustRun();

    expect(File::get("{$folder}/log"))->toBe("finished\n")
        ->and(File::get("{$folder}/exit"))->toBe('0');
});
