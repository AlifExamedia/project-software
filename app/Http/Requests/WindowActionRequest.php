<?php

namespace App\Http\Requests;

use App\Enums\DesktopApp;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WindowActionRequest extends FormRequest
{
    /**
     * A local desktop app: whoever can open it may manage its windows.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * VS Code windows are matched by title or project folder; Chrome windows by id.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $matchTypes = $this->route('app') === DesktopApp::Chrome ? ['id'] : ['title', 'folder'];

        return [
            'match' => ['required', 'string', Rule::in($matchTypes)],
            'value' => ['required', 'string', 'max:1000'],
        ];
    }
}
