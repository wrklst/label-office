<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

class TrackRegisteredRequest extends LabelFormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->nullify(['registered_on']);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', $this->inLabel('tracks')],
            // Empty marks the tracks as not registered.
            'registered_on' => ['nullable', 'date'],
        ];
    }
}
