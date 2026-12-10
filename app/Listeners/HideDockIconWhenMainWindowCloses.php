<?php

namespace App\Listeners;

use App\Services\Desktop\StatusMenu;
use Native\Desktop\Events\Windows\WindowClosed;

class HideDockIconWhenMainWindowCloses
{
    public function __construct(private StatusMenu $statusMenu) {}

    public function handle(WindowClosed $event): void
    {
        $this->statusMenu->mainWindowClosed($event->id);
    }
}
