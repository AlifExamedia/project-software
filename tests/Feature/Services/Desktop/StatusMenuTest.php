<?php

use App\Providers\NativeAppServiceProvider;
use App\Services\Desktop\StatusMenu;
use Illuminate\Http\Client\Request;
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

    // Native dialogs answer Cancel unless a test picks another button.
    $this->dialogAnswer = 1;
    Http::fake(fn (Request $request) => str_ends_with($request->url(), '/alert/message')
        ? Http::response(['result' => $this->dialogAnswer])
        : Http::response());
});

/**
 * The button the next native dialogs answer with: 0 confirms, 1 cancels.
 */
function answerDialogsWith(int $button): void
{
    test()->dialogAnswer = $button;
}

/**
 * The native dialogs shown, in order.
 *
 * @return list<array<string, mixed>>
 */
function nativeDialogs(): array
{
    return collect(nativeCalls())
        ->filter(fn (array $call): bool => $call[0] === 'alert/message')
        ->map(fn (array $call): array => $call[1])
        ->values()
        ->all();
}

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
    test('the app sets its app menu, opens its window, keeps its Dock icon and adds a menu bar icon that only shows a menu', function () {
        bootNativeApp();

        expect(nativeEndpoints())->toBe(['menu', 'dock/show', 'window/open', 'menu-bar/create']);

        [, $window] = nativeCalls()[2];
        expect($window)->toMatchArray(['id' => 'main', 'title' => 'Herd Launcher', 'width' => 1360, 'height' => 880, 'rememberState' => true]);

        [, $menuBar] = nativeCalls()[3];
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

        $quit = collect(nativeCalls()[3][1]['contextMenu'])->last();
        expect($quit)->toMatchArray(['label' => 'Quit Herd Launcher', 'id' => StatusMenu::QUIT_ITEM])
            ->not->toHaveKey('role');
    });

    test('the app menu Quit and Cmd+Q ask first instead of quitting at once', function () {
        bootNativeApp();

        [$endpoint, $payload] = nativeCalls()[0];
        expect($endpoint)->toBe('menu');

        $appMenu = $payload['items'][0];
        $otherMenus = array_slice($payload['items'], 1);
        expect($appMenu['label'])->toBe('Herd Launcher');

        $quit = collect($appMenu['submenu'])->last();
        expect($quit)->toMatchArray(['label' => 'Quit Herd Launcher', 'id' => StatusMenu::QUIT_ITEM, 'accelerator' => 'CmdOrCtrl+Q'])
            ->not->toHaveKey('role');
        expect(collect($appMenu['submenu'])->pluck('role')->filter()->values()->all())->toBe(['about', 'hide']);

        expect(array_column($otherMenus, 'role'))->toBe(['fileMenu', 'editMenu', 'viewMenu', 'windowMenu']);
    });

    test('opening the app again while it runs brings the window back without a second menu bar icon', function () {
        bootNativeApp();
        bootNativeApp();

        expect(nativeEndpoints())->toBe(['menu', 'dock/show', 'window/open', 'menu-bar/create', 'menu', 'dock/show', 'window/open']);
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

    test('Stop All Terminals asks first, then stops only the running terminals and updates the menu', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']], 'blog' => ['files' => ['artisan']]]);
        $childProcess = ChildProcess::fake();

        $first = startMenuTestTerminal('shop', ['preset' => 'queue-work']);
        $second = startMenuTestTerminal('blog', ['command' => 'npm run dev']);
        $finished = startMenuTestTerminal('blog', ['command' => 'php artisan about']);
        File::put(storage_path("app/terminals/{$finished['id']}.exit"), '0');

        answerDialogsWith(0);
        clickMenuItem(StatusMenu::STOP_TERMINALS_ITEM);

        expect(nativeDialogs())->toHaveCount(1);
        expect(nativeDialogs()[0])->toMatchArray([
            'message' => 'Stop 2 running terminals?',
            'type' => 'warning',
            'buttons' => ['Stop All Terminals', 'Cancel'],
            'defaultId' => 1,
            'cancelId' => 1,
        ]);
        expect(nativeDialogs()[0]['detail'])
            ->toContain('queue:work (shop)', 'npm run dev (blog)', 'Their tabs and output stay.')
            ->not->toContain('php artisan about');

        $childProcess->assertStop("terminal-{$first['id']}");
        $childProcess->assertStop("terminal-{$second['id']}");
        expect(fn () => $childProcess->assertStop("terminal-{$finished['id']}"))->toThrow(Exception::class);

        expect(nativeEndpoints())->toBe(['alert/message', 'menu-bar/context-menu']);
        expect(lastMenuBarMenu())->toContain('(No terminals running)', '(Stop All Terminals)');
    });

    test('cancelling Stop All Terminals leaves every terminal running', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']]]);
        $childProcess = ChildProcess::fake();

        $terminal = startMenuTestTerminal('shop', ['preset' => 'queue-work']);

        answerDialogsWith(1);
        clickMenuItem(StatusMenu::STOP_TERMINALS_ITEM);

        expect(nativeDialogs())->toHaveCount(1);
        expect(nativeDialogs()[0]['message'])->toBe('Stop 1 running terminal?');
        expect(nativeDialogs()[0]['detail'])->toBe("• queue:work (shop)\n\nIts tab and output stay.");
        expect(fn () => $childProcess->assertStop("terminal-{$terminal['id']}"))->toThrow(Exception::class);
        expect(lastMenuBarMenu())->toContain('(1 terminal running)', 'Stop All Terminals');
    });

    test('Stop All Terminals asks nothing once no terminal is running', function () {
        clickMenuItem(StatusMenu::STOP_TERMINALS_ITEM);

        expect(nativeEndpoints())->toBe(['menu-bar/context-menu']);
    });

    test('Quit asks first and quits when confirmed', function () {
        answerDialogsWith(0);
        clickMenuItem(StatusMenu::QUIT_ITEM);

        expect(nativeDialogs())->toHaveCount(1);
        expect(nativeDialogs()[0])->toMatchArray([
            'message' => 'Quit Herd Launcher?',
            'detail' => 'No terminals are running.',
            'buttons' => ['Quit', 'Cancel'],
            'defaultId' => 1,
            'cancelId' => 1,
        ]);
        expect(nativeEndpoints())->toBe(['alert/message', 'app/quit']);
    });

    test('Quit lists the running terminal it will stop', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']]]);
        startMenuTestTerminal('shop', ['command' => 'npm run dev']);

        answerDialogsWith(0);
        clickMenuItem(StatusMenu::QUIT_ITEM);

        expect(nativeDialogs()[0]['detail'])->toBe("This running terminal will be stopped:\n• npm run dev (shop)");
        expect(nativeEndpoints())->toContain('app/quit');
    });

    test('Quit lists every running terminal it will stop', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']], 'blog' => ['files' => ['artisan']]]);
        startMenuTestTerminal('shop', ['command' => 'npm run dev']);
        startMenuTestTerminal('blog', ['preset' => 'queue-work']);

        answerDialogsWith(0);
        clickMenuItem(StatusMenu::QUIT_ITEM);

        expect(nativeDialogs()[0]['detail'])->toBe("These 2 running terminals will be stopped:\n• npm run dev (shop)\n• queue:work (blog)");
    });

    test('cancelling Quit keeps the app running', function () {
        answerDialogsWith(1);
        clickMenuItem(StatusMenu::QUIT_ITEM);

        expect(nativeEndpoints())->toBe(['alert/message']);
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
