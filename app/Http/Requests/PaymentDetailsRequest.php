<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

class PaymentDetailsRequest extends LabelFormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['payment_details' => self::clean($this->input('payment_details'))]);
    }

    /**
     * An empty field is none, and a line ends the same way whichever
     * browser sent it, so the same details are never taken for a change.
     */
    public static function clean(mixed $value): mixed
    {
        return is_string($value) ? (trim($value) === '' ? null : str_replace(["\r\n", "\r"], "\n", $value)) : $value;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'payment_details' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
