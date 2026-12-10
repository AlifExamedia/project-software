<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartTerminalRequest;
use App\Services\Herd\Project;
use App\Services\Terminals\CommandCatalog;
use App\Services\Terminals\TerminalManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

class TerminalController extends Controller
{
    public function __construct(private TerminalManager $terminals) {}

    /**
     * Every terminal, running or finished, for all projects.
     */
    public function index(): JsonResponse
    {
        return response()->json(['terminals' => $this->terminals->all()]);
    }

    /**
     * Run a preset, a typed command, or an earlier terminal's command again,
     * in a new terminal for the project.
     */
    public function store(StartTerminalRequest $request, Project $project, CommandCatalog $catalog): JsonResponse
    {
        $preset = $request->validated('preset');
        $rerun = $request->validated('rerun');

        if (is_string($rerun)) {
            $previous = $this->terminals->find($rerun);

            if ($previous === null || $previous['project'] !== $project->name) {
                return response()->json(['message' => 'That terminal no longer exists.'], 404);
            }

            $label = $previous['label'];
            $command = $previous['command'];
        } elseif (is_string($preset)) {
            if (! $catalog->isAvailableFor($preset, $project)) {
                return response()->json(['message' => "{$catalog->label($preset)} can't run in {$project->name}: the file it needs is missing."], 422);
            }

            $label = $catalog->label($preset);
            $command = $catalog->commandFor($preset, $project);
        } else {
            $typed = trim((string) $request->validated('command'));
            $label = Str::limit($typed, 40);
            $command = $catalog->customCommand($typed, $project);
        }

        try {
            $terminal = $this->terminals->start($project, $label, $command);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return response()->json(['terminal' => $terminal], 201);
    }

    /**
     * New output since `offset`, and the terminal's current status.
     */
    public function output(Request $request, string $terminal): JsonResponse
    {
        $validated = $request->validate([
            'offset' => ['nullable', 'integer', 'min:0'],
        ]);

        $found = $this->terminals->find($terminal);

        abort_if($found === null, 404);

        $offset = isset($validated['offset']) ? (int) $validated['offset'] : null;

        return response()->json([
            ...$this->terminals->output($terminal, $offset),
            'terminal' => $found,
        ]);
    }

    public function stop(string $terminal): JsonResponse
    {
        abort_if($this->terminals->find($terminal) === null, 404);

        $this->terminals->stop($terminal);

        return response()->json(['terminal' => $this->terminals->find($terminal)]);
    }

    /**
     * Stop every running terminal of a project.
     */
    public function stopProject(Project $project): JsonResponse
    {
        return response()->json(['stopped' => $this->terminals->stopProject($project->name)]);
    }

    /**
     * Close a finished terminal and delete its output.
     */
    public function destroy(string $terminal): JsonResponse
    {
        abort_if($this->terminals->find($terminal) === null, 404);

        try {
            $this->terminals->forget($terminal);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }
}
