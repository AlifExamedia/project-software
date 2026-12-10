<?php

namespace App\Http\Requests;

use App\Services\Terminals\CommandCatalog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartTerminalRequest extends FormRequest
{
    /**
     * A local desktop app: whoever can open it may run commands.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A preset button, a typed command, or the id of a terminal to run again.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'preset' => ['nullable', 'required_without_all:command,rerun', 'prohibits:command,rerun', 'string', Rule::in(app(CommandCatalog::class)->keys())],
            'command' => ['nullable', 'required_without_all:preset,rerun', 'prohibits:rerun', 'string', 'max:2000'],
            'rerun' => ['nullable', 'required_without_all:preset,command', 'string', 'regex:/^[0-9a-z]{26}$/'],
        ];
    }
}
