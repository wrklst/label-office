<?php

namespace App\Http\Requests;

use App\Models\Agreement;
use App\Models\AgreementDeliverable;
use App\Models\ReleaseIntake;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class AgreementRequest extends LabelFormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->nullify(['artist_payee_id']);

        // A row left without a title is dropped, and no row at all is an empty list.
        $items = $this->input('deliverable_items', []);
        $this->merge(['deliverable_items' => is_array($items) ? array_values(array_filter($items, fn (mixed $item): bool => ! is_array($item) || filled($item['title'] ?? null))) : $items]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'agreement_template_id' => ['required', 'integer', $this->inLabel('agreement_templates')],
            'licensor' => ['required', Rule::in(['label', 'artist'])],
            'payee_id' => ['required', 'integer', $this->inLabel('payees')],
            'artist_payee_id' => ['nullable', 'required_if:licensor,artist', 'integer', 'different:payee_id', $this->inLabel('payees')],
            'release_ids' => ['array'],
            'release_ids.*' => ['integer', 'distinct', $this->inLabel('releases')],
            'track_ids' => ['array'],
            // The tracks on offer are those of the chosen releases. One that is on two of them arrives twice.
            'track_ids.*' => ['integer', Rule::exists('release_track', 'track_id')->whereIn('release_id', array_filter((array) $this->input('release_ids'), 'is_numeric') ?: [0])],
            // What is to be delivered is the list below; the text is made of it.
            'terms' => ['array:'.implode(',', array_keys(Arr::except(Agreement::TERMS, 'deliverables')))],
            'deliverable_items' => ['array', 'max:50', function (string $attribute, mixed $items, Closure $fail): void {
                if (is_array($items) && count(array_filter($items, fn (mixed $item): bool => is_array($item) && ($item['kind'] ?? null) === AgreementDeliverable::METADATA)) > 1) {
                    $fail('An agreement asks for one metadata sheet at most: it covers every track.');
                }
            }],
            'deliverable_items.*' => ['array:title,kind'],
            'deliverable_items.*.title' => ['required', 'string', 'max:990'],
            'deliverable_items.*.kind' => ['required', Rule::in([AgreementDeliverable::FILE, AgreementDeliverable::METADATA])],
            // The release intake it is drafted from: done, not drafted from yet, and for the same payee and release.
            'intake_id' => ['nullable', 'integer', $this->inLabel('release_intakes')
                ->where('status', ReleaseIntake::COMPLETE)
                ->whereNull('agreement_id')
                ->where('payee_id', is_numeric($this->input('payee_id')) ? (int) $this->input('payee_id') : 0)
                ->whereIn('release_id', array_filter((array) $this->input('release_ids'), 'is_numeric') ?: [0])],
            'terms.*' => ['nullable', 'string', 'max:5000'],
            'terms.share' => ['nullable', 'numeric', 'between:0,100'],
            'terms.publishing_share' => ['nullable', 'numeric', 'between:0,100'],
            // The label keeps what the shares do not hand out, so together they cannot pass 100.
            'terms.artist_share' => ['nullable', 'numeric', 'between:0,'.(100 - (is_numeric($this->input('terms.share')) ? min(100, max(0, (float) $this->input('terms.share'))) : 0))],
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'artist_payee_id.required_if' => 'Choose the artist who grants the rights.',
            'artist_payee_id.different' => 'The artist and the payee have to be two different payees.',
            'intake_id.exists' => 'The release intake this was drafted from is not complete, has its agreement already, or is for another payee or release. Keep its payee and release, or draft the agreement without it.',
        ];
    }
}
