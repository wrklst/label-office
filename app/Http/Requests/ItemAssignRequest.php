<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

class ItemAssignRequest extends LabelFormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', $this->inLabel('items')],
            'release_id' => ['required', 'integer', $this->inLabel('releases')],
        ];
    }
}
