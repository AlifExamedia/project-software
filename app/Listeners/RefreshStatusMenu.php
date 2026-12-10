<?php

namespace App\Listeners;

use App\Services\Desktop\StatusMenu;
use Native\Desktop\Events\ChildProcess\ProcessExited;
use Native\Desktop\Events\ChildProcess\ProcessSpawned;

/**
 * Keeps the menu bar menu's terminal count current as terminals start and end.
 */
class RefreshStatusMenu
{
    public function __construct(private StatusMenu $statusMenu) {}

    public function handle(ProcessSpawned|ProcessExited $event): void
    {
        $this->statusMenu->refresh();
    }
}
