<?php

namespace App\Http\Requests;

use App\Enums\ApiAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class ApiTokenRequest extends LabelFormRequest
{
    /** How long a token can be made to last, in days. */
    public const array DAYS = [30, 90, 365];

    /** The choice of a token that lasts until it is deleted. */
    public const string NO_END = 'never';

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'access' => ['required', Rule::enum(ApiAccess::class)],
            'expires' => ['required', Rule::in([...array_map(strval(...), self::DAYS), self::NO_END])],
        ];
    }

    public function access(): ApiAccess
    {
        return ApiAccess::from($this->validated('access'));
    }

    /**
     * When the token ends, or null for one that lasts until it is deleted.
     */
    public function expiresAt(): ?CarbonImmutable
    {
        return $this->validated('expires') === self::NO_END
            ? null
            : CarbonImmutable::now()->addDays((int) $this->validated('expires'));
    }
}
