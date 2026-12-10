<?php

namespace App\Http\Controllers;

use App\Services\Herd\HerdProjects;
use Illuminate\Http\RedirectResponse;

class ProjectController extends Controller
{
    /**
     * Ask Herd for the project list again (new folders, changed isolation).
     */
    public function refresh(HerdProjects $herd): RedirectResponse
    {
        $herd->refresh();

        return to_route('home');
    }
}
