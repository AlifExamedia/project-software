<?php

namespace App\Services\Desktop;

use App\Enums\TerminalStatus;
use App\Services\Terminals\TerminalManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Native\Desktop\Facades\Dock;
use Native\Desktop\Facades\Menu;
use Native\Desktop\Facades\MenuBar;
use Native\Desktop\Facades\Window;
use Native\Desktop\Menu\Menu as NativeMenu;

/**
 * The app's icon in the macOS menu bar, and the main window it opens.
 *
 * Closing the main window keeps the app running in the menu bar and takes
 * its icon out of the Dock. Clicking the menu bar icon shows a menu (open
 * the window, see and stop running terminals, quit) rather than the window.
 */
class StatusMenu
{
    public const string MAIN_WINDOW = 'main';

    public const string OPEN_WINDOW_ITEM = 'status-menu.open-window';

    public const string STOP_TERMINALS_ITEM = 'status-menu.stop-terminals';

    public function __construct(private TerminalManager $terminals) {}

    /**
     * Put the icon in the menu bar, once per launch of the app.
     *
     * NativePHP calls the app's boot() again when the app is activated with no
     * window open (opened again from Finder or Spotlight), and a second
     * MenuBar::create() would add a second icon.
     */
    public function install(): void
    {
        if (! Cache::add($this->installedKey(), true, now()->addWeek())) {
            return;
        }

        MenuBar::create()
            ->onlyShowContextMenu()
            ->showDockIcon()
            ->tooltip((string) config('app.name'))
            ->withContextMenu($this->menu());
    }

    /**
     * Rebuild the menu, so it shows the current terminals.
     */
    public function refresh(): void
    {
        MenuBar::contextMenu($this->menu());
    }

    /**
     * Open the main window, or bring it to the front, with the app back in the Dock.
     */
    public function openMainWindow(): void
    {
        Dock::show();

        Window::open(self::MAIN_WINDOW)
            ->title((string) config('app.name'))
            ->width(1360)
            ->height(880)
            ->minWidth(1040)
            ->minHeight(640)
            ->rememberState();
    }

    /**
     * Closing the main window leaves the app in the menu bar only.
     */
    public function mainWindowClosed(string $windowId): void
    {
        if ($windowId !== self::MAIN_WINDOW) {
            return;
        }

        Dock::hide();
    }

    /**
     * Act on a click in the menu. Clicks in other menus are ignored.
     */
    public function handleClick(?string $itemId): void
    {
        match ($itemId) {
            self::OPEN_WINDOW_ITEM => $this->openMainWindow(),
            self::STOP_TERMINALS_ITEM => $this->stopRunningTerminals(),
            default => null,
        };
    }

    public function menu(): NativeMenu
    {
        $running = $this->runningTerminalCount();
        $appName = (string) config('app.name');

        return Menu::make(
            Menu::label($appName)->disabled(),
            Menu::label($running === 0 ? 'No terminals running' : $running.' '.Str::plural('terminal', $running).' running')->disabled(),
            Menu::separator(),
            Menu::label('Open '.$appName)->id(self::OPEN_WINDOW_ITEM),
            $running === 0
                ? Menu::label('Stop All Terminals')->id(self::STOP_TERMINALS_ITEM)->disabled()
                : Menu::label('Stop All Terminals')->id(self::STOP_TERMINALS_ITEM),
            Menu::separator(),
            Menu::quit('Quit '.$appName),
        );
    }

    private function stopRunningTerminals(): void
    {
        collect($this->terminals->all())
            ->filter(fn (array $terminal): bool => $terminal['status'] === TerminalStatus::Running->value)
            ->each(fn (array $terminal) => $this->terminals->stop($terminal['id']));

        $this->refresh();
    }

    private function runningTerminalCount(): int
    {
        return collect($this->terminals->all())
            ->where('status', TerminalStatus::Running->value)
            ->count();
    }

    /**
     * NativePHP gives every launch a new random secret; only a hash of it is stored.
     */
    private function installedKey(): string
    {
        return 'status-menu-installed:'.hash('sha256', (string) config('nativephp-internal.secret'));
    }
}
