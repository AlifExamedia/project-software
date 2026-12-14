<?php

namespace App\Services\Desktop;

use App\Enums\TerminalStatus;
use App\Services\Terminals\TerminalManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Native\Desktop\Facades\Alert;
use Native\Desktop\Facades\App;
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
 *
 * Stopping all terminals and quitting (from the menu bar, the app menu or
 * Cmd+Q) first ask in a native dialog.
 */
class StatusMenu
{
    public const string MAIN_WINDOW = 'main';

    public const string OPEN_WINDOW_ITEM = 'status-menu.open-window';

    public const string STOP_TERMINALS_ITEM = 'status-menu.stop-terminals';

    public const string QUIT_ITEM = 'status-menu.quit';

    /** The buttons of a native confirmation dialog, by index. */
    private const int CONFIRM_BUTTON = 0;

    private const int CANCEL_BUTTON = 1;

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
     * Replace the default app menu, whose Quit (Cmd+Q) quits at once, with
     * one whose Quit asks first.
     */
    public function installApplicationMenu(): void
    {
        $appName = (string) config('app.name');

        Menu::create(
            Menu::make(
                Menu::about('About '.$appName),
                Menu::separator(),
                Menu::hide('Hide '.$appName),
                Menu::separator(),
                Menu::label('Quit '.$appName)->accelerator('CmdOrCtrl+Q')->id(self::QUIT_ITEM),
            )->label($appName),
            Menu::file(),
            Menu::edit(),
            Menu::view(),
            Menu::window(),
        );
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
            self::STOP_TERMINALS_ITEM => $this->confirmStopRunningTerminals(),
            self::QUIT_ITEM => $this->confirmQuit(),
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
            Menu::label('Quit '.$appName)->id(self::QUIT_ITEM),
        );
    }

    private function confirmStopRunningTerminals(): void
    {
        $running = $this->runningTerminals();

        if ($running->isEmpty()) {
            $this->refresh();

            return;
        }

        $confirmed = $this->confirm(
            message: 'Stop '.$running->count().' running '.Str::plural('terminal', $running->count()).'?',
            detail: $this->terminalLines($running)."\n\n".($running->count() === 1 ? 'Its tab and output stay.' : 'Their tabs and output stay.'),
            confirmLabel: 'Stop All Terminals',
        );

        if ($confirmed) {
            $running->each(fn (array $terminal) => $this->terminals->stop($terminal['id']));
        }

        $this->refresh();
    }

    /**
     * Quitting the app also stops every terminal it started.
     */
    private function confirmQuit(): void
    {
        $appName = (string) config('app.name');
        $running = $this->runningTerminals();

        $detail = $running->isEmpty()
            ? 'No terminals are running.'
            : ($running->count() === 1 ? 'This running terminal' : 'These '.$running->count().' running terminals')
                ." will be stopped:\n".$this->terminalLines($running);

        if ($this->confirm(message: 'Quit '.$appName.'?', detail: $detail, confirmLabel: 'Quit')) {
            App::quit();
        }
    }

    /**
     * Ask in a native dialog. Cancel is the default button, so Return and Escape cancel.
     */
    private function confirm(string $message, string $detail, string $confirmLabel): bool
    {
        $answer = Alert::new()
            ->type('warning')
            ->title((string) config('app.name'))
            ->detail($detail)
            ->buttons([$confirmLabel, 'Cancel'])
            ->defaultId(self::CANCEL_BUTTON)
            ->cancelId(self::CANCEL_BUTTON)
            ->show($message);

        return $answer === self::CONFIRM_BUTTON;
    }

    /**
     * @param  Collection<int, array{id: string, project: string, label: string, command: string, startedAt: string, status: string, exitCode: int|null}>  $terminals
     */
    private function terminalLines(Collection $terminals): string
    {
        return $terminals
            ->map(fn (array $terminal): string => '• '.$terminal['label'].' ('.$terminal['project'].')')
            ->implode("\n");
    }

    /**
     * @return Collection<int, array{id: string, project: string, label: string, command: string, startedAt: string, status: string, exitCode: int|null}>
     */
    private function runningTerminals(): Collection
    {
        return collect($this->terminals->all())
            ->where('status', TerminalStatus::Running->value)
            ->values();
    }

    private function runningTerminalCount(): int
    {
        return $this->runningTerminals()->count();
    }

    /**
     * NativePHP gives every launch a new random secret; only a hash of it is stored.
     */
    private function installedKey(): string
    {
        return 'status-menu-installed:'.hash('sha256', (string) config('nativephp-internal.secret'));
    }
}
