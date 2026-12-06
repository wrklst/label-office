<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * What a payee says about themselves. Whose details they are is decided
 * by the controller from the user's own memberships, never by the request.
 */
class MyDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(collect(['legal_name', 'address', 'country', 'vat_id', 'payment_details'])
            ->mapWithKeys(fn (string $key): array => [$key => PaymentDetailsRequest::clean($this->input($key))])
            ->all());

        if (is_string($this->input('country'))) {
            $this->merge(['country' => strtoupper($this->input('country'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'legal_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'vat_id' => ['nullable', 'string', 'max:50'],
            'payment_details' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
