<?php

use App\Providers\NativeAppServiceProvider;
use App\Services\Desktop\StatusMenu;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Native\Desktop\Events\ChildProcess\ProcessExited;
use Native\Desktop\Events\ChildProcess\ProcessSpawned;
use Native\Desktop\Events\Menu\MenuItemClicked;
use Native\Desktop\Events\Windows\WindowClosed;
use Native\Desktop\Facades\ChildProcess;

beforeEach(function () {
    config([
        'app.name' => 'Herd Launcher',
        'nativephp-internal.api_url' => 'http://native.test/api/',
        'nativephp-internal.secret' => 'launch-one',
    ]);

    useTemporaryStorage();
    ChildProcess::fake();
    Http::fake();
});

/**
 * The calls the app made to the NativePHP runtime, as "endpoint" => payload pairs in order.
 *
 * @return list<array{0: string, 1: array<string, mixed>}>
 */
function nativeCalls(): array
{
    return Http::recorded()
        ->map(fn (array $pair): array => [
            str_replace('http://native.test/api/', '', $pair[0]->url()),
            $pair[0]->data(),
        ])
        ->values()
        ->all();
}

/**
 * @return list<string>
 */
function nativeEndpoints(): array
{
    return array_column(nativeCalls(), 0);
}

/**
 * The labels of the last menu sent to the menu bar. A label in brackets can't be clicked.
 *
 * @return list<string>
 */
function lastMenuBarMenu(): array
{
    $call = collect(nativeCalls())
        ->last(fn (array $call): bool => in_array($call[0], ['menu-bar/create', 'menu-bar/context-menu'], true));

    expect($call)->not->toBeNull();

    return array_map(function (array $item): string {
        $label = $item['label'] ?? ($item['type'] === 'separator' ? '---' : $item['role']);

        return ($item['enabled'] ?? true) ? $label : "({$label})";
    }, $call[1]['contextMenu']);
}

function bootNativeApp(): void
{
    app(NativeAppServiceProvider::class)->boot();
}

/**
 * Start a terminal through the API and return its JSON.
 *
 * @param  array<string, string>  $payload
 * @return array<string, mixed>
 */
function startMenuTestTerminal(string $project, array $payload): array
{
    return test()->postJson(route('terminals.store', $project), $payload)->assertCreated()->json('terminal');
}

function clickMenuItem(string $id): void
{
    event(new MenuItemClicked(['id' => $id, 'label' => 'whatever', 'checked' => false]));
}

describe('launch', function () {
    test('the app opens its window, keeps its Dock icon and adds a menu bar icon that only shows a menu', function () {
        bootNativeApp();

        expect(nativeEndpoints())->toBe(['dock/show', 'window/open', 'menu-bar/create']);

        [, $window] = nativeCalls()[1];
        expect($window)->toMatchArray(['id' => 'main', 'title' => 'Herd Launcher', 'width' => 1360, 'height' => 880, 'rememberState' => true]);

        [, $menuBar] = nativeCalls()[2];
        expect($menuBar)->toMatchArray(['onlyShowContextMenu' => true, 'showDockIcon' => true, 'tooltip' => 'Herd Launcher']);
    });

    test('the menu offers to open the app and to quit, and says no terminals are running', function () {
        bootNativeApp();

        expect(lastMenuBarMenu())->toBe([
            '(Herd Launcher)',
            '(No terminals running)',
            '---',
            'Open Herd Launcher',
            '(Stop All Terminals)',
            '---',
            'Quit Herd Launcher',
        ]);

        $quit = collect(nativeCalls()[2][1]['contextMenu'])->last();
        expect($quit)->toMatchArray(['type' => 'role', 'role' => 'quit']);
    });

    test('opening the app again while it runs brings the window back without a second menu bar icon', function () {
        bootNativeApp();
        bootNativeApp();

        expect(nativeEndpoints())->toBe(['dock/show', 'window/open', 'menu-bar/create', 'dock/show', 'window/open']);
    });

    test('every launch of the app gets its menu bar icon', function () {
        bootNativeApp();

        config(['nativephp-internal.secret' => 'launch-two']);
        bootNativeApp();

        expect(array_count_values(nativeEndpoints())['menu-bar/create'])->toBe(2);
    });
});

describe('closing the window', function () {
    test('closing the main window takes the app out of the Dock and keeps it running', function () {
        event(new WindowClosed('main'));

        expect(nativeEndpoints())->toBe(['dock/hide']);
    });

    test('closing some other window leaves the Dock alone', function () {
        event(new WindowClosed('settings'));

        expect(nativeEndpoints())->toBe([]);
    });
});

describe('menu clicks', function () {
    test('Open brings the main window back and puts the app back in the Dock', function () {
        clickMenuItem(StatusMenu::OPEN_WINDOW_ITEM);

        expect(nativeEndpoints())->toBe(['dock/show', 'window/open']);
        expect(nativeCalls()[1][1]['id'])->toBe('main');
    });

    test('Stop All Terminals stops only the running terminals and updates the menu', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']], 'blog' => ['files' => ['artisan']]]);
        $childProcess = ChildProcess::fake();

        $first = startMenuTestTerminal('shop', ['preset' => 'queue-work']);
        $second = startMenuTestTerminal('blog', ['command' => 'npm run dev']);
        $finished = startMenuTestTerminal('blog', ['command' => 'php artisan about']);
        File::put(storage_path("app/terminals/{$finished['id']}.exit"), '0');

        clickMenuItem(StatusMenu::STOP_TERMINALS_ITEM);

        $childProcess->assertStop("terminal-{$first['id']}");
        $childProcess->assertStop("terminal-{$second['id']}");
        expect(fn () => $childProcess->assertStop("terminal-{$finished['id']}"))->toThrow(Exception::class);

        expect(nativeEndpoints())->toBe(['menu-bar/context-menu']);
        expect(lastMenuBarMenu())->toContain('(No terminals running)', '(Stop All Terminals)');
    });

    test('a click in another menu does nothing', function () {
        clickMenuItem('some-app-menu-item');
        event(new MenuItemClicked(['label' => 'No id']));

        expect(nativeEndpoints())->toBe([]);
    });
});

describe('terminal count', function () {
    test('the menu counts running terminals and lets them be stopped', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']]]);

        startMenuTestTerminal('shop', ['preset' => 'queue-work']);
        app(StatusMenu::class)->refresh();
        expect(lastMenuBarMenu())->toContain('(1 terminal running)', 'Stop All Terminals');

        startMenuTestTerminal('shop', ['command' => 'npm run dev']);
        app(StatusMenu::class)->refresh();
        expect(lastMenuBarMenu())->toContain('(2 terminals running)', 'Stop All Terminals');
    });

    test('the menu is rebuilt whenever a terminal process starts or ends', function () {
        event(new ProcessSpawned('terminal-01k0000000000000000000000'));
        event(new ProcessExited('terminal-01k0000000000000000000000', 0));

        expect(nativeEndpoints())->toBe(['menu-bar/context-menu', 'menu-bar/context-menu']);
    });
});
