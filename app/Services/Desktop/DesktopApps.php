<?php

namespace App\Services\Desktop;

use App\Enums\DesktopApp;
use App\Services\Herd\Project;
use App\Services\Shell\LoginShell;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Process;

/**
 * Opens, lists, focuses, closes and quits VS Code and Chrome through macOS's
 * `open` and `osascript`.
 */
class DesktopApps
{
    private const int SCRIPT_TIMEOUT_SECONDS = 15;

    public const string ACCESSIBILITY_SETTINGS = 'x-apple.systempreferences:com.apple.preference.security?Privacy_Accessibility';

    public const string AUTOMATION_SETTINGS = 'x-apple.systempreferences:com.apple.preference.security?Privacy_Automation';

    public function __construct(private LoginShell $shell) {}

    /**
     * Open VS Code, or a project folder in it. A folder that is already open
     * brings its window to the front instead of opening a second one.
     *
     * Folders go through VS Code's own `code` CLI. `open -b` delivers them as
     * macOS open-file events, and VS Code merges events that arrive close
     * together into one "Untitled (Workspace)" window holding both folders.
     */
    public function openVsCode(?Project $project = null): bool
    {
        $bundleCommand = ['/usr/bin/open', '-b', DesktopApp::VsCode->bundleIdentifier()];

        if ($project === null) {
            return $this->runCommand($bundleCommand);
        }

        $appPath = $this->applicationPath(DesktopApp::VsCode);

        if ($appPath === null) {
            return $this->runCommand([...$bundleCommand, $project->path]);
        }

        // A clean environment: with VSCODE_IPC_HOOK_CLI (set when this app was
        // started from a VS Code terminal) the CLI would hand the folder to a
        // remote CLI, and NODE_OPTIONS would be passed on to VS Code.
        return $this->runCommand([
            '/usr/bin/env',
            '-i',
            'HOME='.$this->shell->homeDirectory(),
            'PATH=/usr/bin:/bin:/usr/sbin:/sbin',
            $appPath.'/Contents/Resources/app/bin/code',
            $project->path,
        ]);
    }

    /**
     * Where the app is installed, asked from Launch Services by bundle id
     * (the app is not launched). Null when it isn't installed.
     */
    public function applicationPath(DesktopApp $app): ?string
    {
        $script = sprintf(
            'ObjC.import("AppKit"); const url = $.NSWorkspace.sharedWorkspace.URLForApplicationWithBundleIdentifier("%s"); url.isNil() ? "" : url.path.js',
            $app->bundleIdentifier(),
        );

        try {
            $result = Process::timeout(self::SCRIPT_TIMEOUT_SECONDS)->run(['/usr/bin/osascript', '-l', 'JavaScript', '-e', $script]);
        } catch (ProcessTimedOutException) {
            return null;
        }

        $path = trim($result->output());

        return $result->successful() && $path !== '' && is_dir($path) ? $path : null;
    }

    /**
     * Open a new Chrome window, or a project's Herd URL in Chrome.
     */
    public function openChrome(?Project $project = null): bool
    {
        $command = $project === null
            ? ['/usr/bin/open', '-n', '-b', DesktopApp::Chrome->bundleIdentifier(), '--args', '--new-window']
            : ['/usr/bin/open', '-b', DesktopApp::Chrome->bundleIdentifier(), $project->url];

        return $this->runCommand($command);
    }

    /**
     * The app's windows. VS Code windows are matched to a project by the folder
     * name in their title.
     *
     * @param  Collection<int, Project>  $projects
     * @return array{running: bool, windows: list<array{id: string, title: string, minimized: bool, tabs: int|null, project: string|null}>, error: string|null, message: string|null}
     */
    public function windows(DesktopApp $app, Collection $projects): array
    {
        $result = $this->runScript('windows.js', [$app->value]);

        $windows = array_values(collect(is_array($result['windows'] ?? null) ? $result['windows'] : [])
            ->filter(fn (mixed $window): bool => is_array($window) && isset($window['id'], $window['title']))
            ->map(fn (array $window): array => [
                'id' => (string) $window['id'],
                'title' => (string) $window['title'],
                'minimized' => (bool) ($window['minimized'] ?? false),
                'tabs' => isset($window['tabs']) ? (int) $window['tabs'] : null,
                'project' => $app === DesktopApp::VsCode ? $this->projectForTitle((string) $window['title'], $projects)?->name : null,
            ])
            ->all());

        return [
            'running' => (bool) ($result['running'] ?? false),
            'windows' => $windows,
            'error' => isset($result['error']) ? (string) $result['error'] : null,
            'message' => isset($result['message']) ? (string) $result['message'] : null,
        ];
    }

    /**
     * Focus or close one window. VS Code windows are matched by exact title, or
     * by project folder; Chrome windows by id.
     *
     * @param  'focus'|'close'  $action
     * @param  'title'|'folder'|'id'  $matchType
     * @return array{ok: bool, error: string|null, message: string|null}
     */
    public function windowAction(DesktopApp $app, string $action, string $matchType, string $value): array
    {
        $result = $this->runScript('window-action.js', [$app->value, $action, $matchType, $value]);

        return [
            'ok' => (bool) ($result['ok'] ?? false),
            'error' => isset($result['error']) ? (string) $result['error'] : null,
            'message' => isset($result['message']) ? (string) $result['message'] : null,
        ];
    }

    /**
     * Quit the app and all of its windows. The app asks about unsaved work as
     * usual. The script doesn't wait for the app to finish quitting, and a
     * closed app isn't launched first.
     */
    public function quit(DesktopApp $app): bool
    {
        $bundle = $app->bundleIdentifier();

        $script = <<<APPLESCRIPT
            if application id "{$bundle}" is running then
                ignoring application responses
                    tell application id "{$bundle}" to quit
                end ignoring
            end if
            APPLESCRIPT;

        return $this->runCommand(['/usr/bin/osascript', '-e', $script]);
    }

    public function openSettings(string $url): bool
    {
        return $this->runCommand(['/usr/bin/open', $url]);
    }

    /**
     * @param  Collection<int, Project>  $projects
     */
    public function projectForTitle(string $title, Collection $projects): ?Project
    {
        $parts = preg_split('/\s+[—–-]\s+/u', $title) ?: [];

        // The folder comes after the file name, so look from the end.
        foreach (array_reverse($parts) as $part) {
            $project = $projects->first(fn (Project $project): bool => $project->folder() === trim($part));

            if ($project !== null) {
                return $project;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $command
     */
    private function runCommand(array $command): bool
    {
        try {
            return Process::timeout(self::SCRIPT_TIMEOUT_SECONDS)->run($command)->successful();
        } catch (ProcessTimedOutException) {
            return false;
        }
    }

    /**
     * @param  list<string>  $arguments
     * @return array<string, mixed>
     */
    private function runScript(string $script, array $arguments): array
    {
        try {
            $result = Process::timeout(self::SCRIPT_TIMEOUT_SECONDS)
                ->run(['/usr/bin/osascript', '-l', 'JavaScript', resource_path('osascript/'.$script), ...$arguments]);
        } catch (ProcessTimedOutException) {
            return [
                'running' => false,
                'ok' => false,
                'windows' => [],
                'error' => 'timeout',
                'message' => 'macOS did not answer in time. If a permission prompt is open, answer it and try again.',
            ];
        }

        $decoded = json_decode(trim($result->output()), true);

        if ($result->failed() || ! is_array($decoded)) {
            return [
                'running' => false,
                'ok' => false,
                'windows' => [],
                'error' => 'unknown',
                'message' => trim($result->errorOutput()) ?: 'osascript did not return a result.',
            ];
        }

        return $decoded;
    }
}
