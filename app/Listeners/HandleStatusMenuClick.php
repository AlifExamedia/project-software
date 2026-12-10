<?php

namespace App\Listeners;

use App\Services\Desktop\StatusMenu;
use Native\Desktop\Events\Menu\MenuItemClicked;

class HandleStatusMenuClick
{
    public function __construct(private StatusMenu $statusMenu) {}

    public function handle(MenuItemClicked $event): void
    {
        $itemId = $event->item['id'] ?? null;

        $this->statusMenu->handleClick(is_string($itemId) ? $itemId : null);
    }
}
