<?php

namespace App\Http\Requests;

use App\Services\Releases\DdexMessage;
use App\Services\Releases\ZebralutionSheet;
use App\Support\Services;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * What one service card on Connections sends: the switch and the options
 * of that service, and nothing of another one.
 */
class ServiceSettingsRequest extends LabelFormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('origin_country'))) {
            $this->merge(['origin_country' => strtoupper(trim($this->input('origin_country')))]);
        }

        // A party ID is printed as "PA-DPIDA-2014120301-U" and written into a message without the hyphens.
        foreach (['party_id', 'recipient_party_id'] as $id) {
            if (is_string($this->input($id))) {
                $this->merge([$id => strtoupper((string) preg_replace('/[\s\-]+/', '', $this->input($id)))]);
            }
        }

        $this->nullify(['number', 'origin_country', 'price_group', 'work_rights', 'party_id', 'recipient_party_id', 'recipient_name']);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['boolean'],
            ...match ($this->route('service')) {
                Services::ZEBRALUTION => [
                    'number' => ['nullable', 'string', 'max:32'],
                    'origin_country' => ['nullable', 'string', 'size:2', 'alpha:ascii'],
                    'price_group' => ['nullable', 'integer', Rule::in(ZebralutionSheet::PRICE_GROUPS)],
                    'work_rights' => ['nullable', Rule::in(ZebralutionSheet::WORK_RIGHTS)],
                ],
                Services::BANDCAMP => [
                    'disable_fee' => ['boolean'],
                    'exclude_physical' => ['boolean'],
                ],
                Services::DDEX => [
                    'party_id' => ['nullable', 'string', 'max:32', 'regex:'.DdexMessage::PARTY_ID],
                    'recipient_party_id' => ['nullable', 'string', 'max:32', 'regex:'.DdexMessage::PARTY_ID],
                    'recipient_name' => ['nullable', 'string', 'max:255'],
                ],
                default => [],
            },
        ];
    }
}
