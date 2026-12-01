<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

class LedgerRequest extends LabelFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // The splits that book to the ledger; the form always sends an empty one, so none ticked clears them.
            'splits' => ['nullable', 'array'],
            'splits.*' => ['nullable', 'integer'],
        ];
    }
}
