<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class ReleaseAiRequest extends LabelFormRequest
{
    protected function prepareForValidation(): void
    {
        $this->nullify(['ai_recording', 'ai_composition', 'ai_lyrics']);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ai_recording' => ['nullable', Rule::in(['none', 'partly', 'all'])],
            'ai_composition' => ['nullable', Rule::in(['none', 'partly', 'all'])],
            'ai_lyrics' => ['nullable', Rule::in(['none', 'partly', 'all'])],
            'replace' => ['boolean'],
        ];
    }
}
