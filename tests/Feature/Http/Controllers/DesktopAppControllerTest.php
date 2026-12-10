<?php

use App\Services\Shell\LoginShell;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Make windows.js report the given result for an app.
 *
 * @param  array<string, mixed>  $result
 */
function fakeWindows(string $app, array $result): void
{
    Process::fake(["*windows.js*{$app}*" => Process::result((string) json_encode($result))]);
}

describe('index', function () {
    test('it lists the windows and matches VS Code windows to projects by folder', function () {
        fakeHerdSites(['shop' => []]);
        fakeWindows('vscode', ['running' => true, 'error' => null, 'windows' => [
            ['id' => 'Cart.php — shop', 'title' => 'Cart.php — shop', 'minimized' => false, 'tabs' => null],
            ['id' => 'notes.md — scratch', 'title' => 'notes.md — scratch', 'minimized' => true, 'tabs' => null],
        ]]);
        fakeWindows('chrome', ['running' => true, 'error' => null, 'windows' => [
            ['id' => '42', 'title' => 'Shop', 'minimized' => false, 'tabs' => 3],
        ]]);

        $this->getJson(route('apps.index'))
            ->assertOk()
            ->assertExactJson([
                'vscode' => ['running' => true, 'error' => null, 'message' => null, 'windows' => [
                    ['id' => 'Cart.php — shop', 'title' => 'Cart.php — shop', 'minimized' => false, 'tabs' => null, 'project' => 'shop'],
                    ['id' => 'notes.md — scratch', 'title' => 'notes.md — scratch', 'minimized' => true, 'tabs' => null, 'project' => null],
                ]],
                'chrome' => ['running' => true, 'error' => null, 'message' => null, 'windows' => [
                    ['id' => '42', 'title' => 'Shop', 'minimized' => false, 'tabs' => 3, 'project' => null],
                ]],
            ]);
    });

    test('it reports a missing permission', function () {
        fakeHerdSites([]);
        fakeWindows('vscode', ['running' => true, 'windows' => [], 'error' => 'accessibility', 'message' => 'osascript is not allowed assistive access.']);
        fakeWindows('chrome', ['running' => false, 'windows' => [], 'error' => null]);

        $this->getJson(route('apps.index'))
            ->assertOk()
            ->assertJsonPath('vscode.error', 'accessibility')
            ->assertJsonPath('chrome.running', false);
    });

    test('it reports an error when osascript fails', function () {
        fakeHerdSites([]);
        Process::fake(['*windows.js*' => Process::result(output: '', errorOutput: 'execution error', exitCode: 1)]);

        $this->getJson(route('apps.index'))
            ->assertOk()
            ->assertJsonPath('vscode.error', 'unknown')
            ->assertJsonPath('vscode.message', 'execution error');
    });
});

describe('open', function () {
    test('it opens a project folder with the code CLI inside the VS Code app, in a clean environment', function () {
        $root = fakeHerdSites(['shop' => []]);
        $appPath = $root.'/Visual Studio Code.app';
        File::ensureDirectoryExists($appPath);
        Process::fake([
            '*URLForApplicationWithBundleIdentifier("com.microsoft.VSCode")*' => Process::result($appPath."\n"),
            '*/usr/bin/env*' => Process::result(),
        ]);

        $this->postJson(route('apps.open', 'vscode'), ['project' => 'shop'])->assertOk();

        Process::assertRan(fn ($process): bool => $process->command === [
            '/usr/bin/env',
            '-i',
            'HOME='.app(LoginShell::class)->homeDirectory(),
            'PATH=/usr/bin:/bin:/usr/sbin:/sbin',
            $appPath.'/Contents/Resources/app/bin/code',
            "{$root}/shop",
        ]);
        Process::assertNotRan(fn ($process): bool => ($process->command[0] ?? null) === '/usr/bin/open');
    });

    test('it opens a project folder with open -b when the VS Code app cannot be located', function () {
        $root = fakeHerdSites(['shop' => []]);
        Process::fake([
            '*URLForApplicationWithBundleIdentifier*' => Process::result(''),
            '*/usr/bin/open*' => Process::result(),
        ]);

        $this->postJson(route('apps.open', 'vscode'), ['project' => 'shop'])->assertOk();

        Process::assertRan(fn ($process): bool => $process->command === ['/usr/bin/open', '-b', 'com.microsoft.VSCode', "{$root}/shop"]);
    });

    test('it opens VS Code without a project', function () {
        Process::fake(['*/usr/bin/open*' => Process::result()]);

        $this->postJson(route('apps.open', 'vscode'))->assertOk();

        Process::assertRan(fn ($process): bool => $process->command === ['/usr/bin/open', '-b', 'com.microsoft.VSCode']);
    });

    test('it reports when VS Code could not open the folder', function () {
        fakeHerdSites(['shop' => []]);
        Process::fake([
            '*URLForApplicationWithBundleIdentifier*' => Process::result(''),
            '*/usr/bin/open*' => Process::result(exitCode: 1),
        ]);

        $this->postJson(route('apps.open', 'vscode'), ['project' => 'shop'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Could not open Visual Studio Code.');
    });

    test('it opens a project site in Chrome', function () {
        fakeHerdSites(['shop' => []]);
        Process::fake(['*/usr/bin/open*' => Process::result()]);

        $this->postJson(route('apps.open', 'chrome'), ['project' => 'shop'])->assertOk();

        Process::assertRan(fn ($process): bool => $process->command === ['/usr/bin/open', '-b', 'com.google.Chrome', 'http://shop.test']);
    });

    test('it opens a new Chrome window without a project', function () {
        Process::fake(['*/usr/bin/open*' => Process::result()]);

        $this->postJson(route('apps.open', 'chrome'))->assertOk();

        Process::assertRan(fn ($process): bool => $process->command === ['/usr/bin/open', '-n', '-b', 'com.google.Chrome', '--args', '--new-window']);
    });

    test('it returns 404 for a project herd does not serve', function () {
        fakeHerdSites(['shop' => []]);

        $this->postJson(route('apps.open', 'vscode'), ['project' => 'unknown'])->assertNotFound();
    });

    test('it returns 404 for an app it does not manage', function () {
        $this->postJson('/apps/safari/open')->assertNotFound();
    });
});

describe('windows', function () {
    test('it closes a VS Code window by project folder', function () {
        Process::fake(['*window-action.js*' => Process::result('{"ok":true,"error":null}')]);

        $this->postJson(route('apps.windows.close', 'vscode'), ['match' => 'folder', 'value' => 'shop'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        Process::assertRan(fn ($process): bool => array_slice($process->command, -4) === ['vscode', 'close', 'folder', 'shop']);
    });

    test('it explains a window that is gone with 422', function () {
        Process::fake(['*window-action.js*' => Process::result('{"ok":false,"error":"not_found"}')]);

        $this->postJson(route('apps.windows.focus', 'chrome'), ['match' => 'id', 'value' => '42'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'That window is no longer open, or its title changed. The list has been refreshed.');
    });

    test('it matches Chrome windows only by id', function () {
        Process::fake();

        $this->postJson(route('apps.windows.close', 'chrome'), ['match' => 'title', 'value' => 'Shop'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('match');

        Process::assertNothingRan();
    });
});

test('quit asks the app to quit without launching it when closed', function () {
    Process::fake(['*/usr/bin/osascript*' => Process::result()]);

    $this->postJson(route('apps.quit', 'vscode'))->assertOk();

    Process::assertRan(fn ($process): bool => $process->command[0] === '/usr/bin/osascript'
        && str_contains($process->command[2], 'if application id "com.microsoft.VSCode" is running then')
        && str_contains($process->command[2], 'tell application id "com.microsoft.VSCode" to quit'));
});

test('it opens the accessibility settings pane', function () {
    Process::fake(['*/usr/bin/open*' => Process::result()]);

    $this->postJson(route('settings.open', 'accessibility'))->assertOk();

    Process::assertRan(fn ($process): bool => $process->command === ['/usr/bin/open', 'x-apple.systempreferences:com.apple.preference.security?Privacy_Accessibility']);
});
