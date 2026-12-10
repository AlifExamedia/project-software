<?php

namespace App\Http\Controllers;

use App\Enums\DesktopApp;
use App\Http\Requests\WindowActionRequest;
use App\Services\Desktop\DesktopApps;
use App\Services\Herd\HerdProjects;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use RuntimeException;

class DesktopAppController extends Controller
{
    public function __construct(private DesktopApps $apps) {}

    /**
     * Whether VS Code and Chrome are running, and their windows.
     */
    public function index(HerdProjects $herd): JsonResponse
    {
        try {
            $projects = $herd->all();
        } catch (RuntimeException) {
            $projects = new Collection;
        }

        return response()->json([
            DesktopApp::VsCode->value => $this->apps->windows(DesktopApp::VsCode, $projects),
            DesktopApp::Chrome->value => $this->apps->windows(DesktopApp::Chrome, $projects),
        ]);
    }

    /**
     * Open the app. With a project, VS Code opens its folder and Chrome its Herd URL.
     */
    public function open(Request $request, DesktopApp $app, HerdProjects $herd): JsonResponse
    {
        $validated = $request->validate([
            'project' => ['nullable', 'string', 'max:255'],
        ]);

        $project = null;

        if (isset($validated['project'])) {
            $project = $herd->find($validated['project']);

            abort_if($project === null, 404, 'That project is no longer in Herd.');
        }

        $opened = $app === DesktopApp::VsCode
            ? $this->apps->openVsCode($project)
            : $this->apps->openChrome($project);

        if (! $opened) {
            return response()->json(['ok' => false, 'message' => "Could not open {$app->label()}."], 422);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Quit the app with all of its windows.
     */
    public function quit(DesktopApp $app): JsonResponse
    {
        if (! $this->apps->quit($app)) {
            return response()->json(['ok' => false, 'message' => "Could not quit {$app->label()}."], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function focusWindow(WindowActionRequest $request, DesktopApp $app): JsonResponse
    {
        return $this->windowAction($request, $app, 'focus');
    }

    public function closeWindow(WindowActionRequest $request, DesktopApp $app): JsonResponse
    {
        return $this->windowAction($request, $app, 'close');
    }

    /**
     * Open the Privacy & Security pane where the Accessibility or Automation permission is granted.
     */
    public function openSettings(string $pane): JsonResponse
    {
        $this->apps->openSettings($pane === 'automation' ? DesktopApps::AUTOMATION_SETTINGS : DesktopApps::ACCESSIBILITY_SETTINGS);

        return response()->json(['ok' => true]);
    }

    /**
     * @param  'focus'|'close'  $action
     */
    private function windowAction(WindowActionRequest $request, DesktopApp $app, string $action): JsonResponse
    {
        /** @var 'title'|'folder'|'id' $match */
        $match = $request->string('match')->toString();

        $result = $this->apps->windowAction($app, $action, $match, $request->string('value')->toString());

        if ($result['ok']) {
            return response()->json($result);
        }

        $message = match ($result['error']) {
            'not_found' => 'That window is no longer open, or its title changed. The list has been refreshed.',
            'not_running' => "{$app->label()} is not running.",
            'accessibility' => 'This app needs the Accessibility permission to manage VS Code windows.',
            'automation' => "This app needs the Automation permission to control {$app->label()}.",
            'timeout' => $result['message'] ?? 'macOS did not answer in time.',
            default => $result['message'] ?? 'Something went wrong.',
        };

        return response()->json([...$result, 'message' => $message], 422);
    }
}
