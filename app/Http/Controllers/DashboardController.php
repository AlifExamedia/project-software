<?php

namespace App\Http\Controllers;

use App\Services\Herd\HerdProjects;
use App\Services\Herd\Project;
use App\Services\Terminals\CommandCatalog;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class DashboardController extends Controller
{
    public function __invoke(HerdProjects $herd, CommandCatalog $catalog): Response
    {
        $projectsError = null;

        try {
            $projects = $herd->all()->map(fn (Project $project): array => $project->toArray())->all();
        } catch (RuntimeException $exception) {
            $projects = [];
            $projectsError = $exception->getMessage();
        }

        return Inertia::render('dashboard', [
            'projects' => $projects,
            'projectsError' => $projectsError,
            'presets' => $catalog->presets(),
        ]);
    }
}
