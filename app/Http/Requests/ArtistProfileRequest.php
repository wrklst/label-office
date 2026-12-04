<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * What a website shows about an artist: address, biography, links and contacts.
 */
class ArtistProfileRequest extends LabelFormRequest
{
    /**
     * An empty list of links arrives as an empty field, and an address is taken as typed, in lower case.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::lower(trim((string) $this->input('slug'))),
            'links' => array_values(array_filter((array) $this->input('links'), is_array(...))),
        ]);
        $this->nullify(['bio', 'booking_contact', 'booking_email', 'promo_email']);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('artists', 'slug')->where('label_id', $this->label()->id)->ignore($this->route('artist'))],
            'on_roster' => ['boolean'],
            'bio' => ['nullable', 'string', 'max:20000'],
            'links' => ['array', 'max:50'],
            'links.*.label' => ['nullable', 'string', 'max:255'],
            // Only web addresses: a link is put on a page as it is, and "javascript:" must never get there.
            'links.*.url' => ['required', 'string', 'max:1000', 'url:https,http'],
            'booking_contact' => ['nullable', 'string', 'max:255'],
            'booking_email' => ['nullable', 'email', 'max:255'],
            'promo_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'The address may only have lower-case letters, digits and single hyphens between them.',
            'slug.unique' => 'Another artist of this label has this address already.',
            'links.*.url.required' => 'Enter the address of the link, or remove the row.',
            'links.*.url.url' => 'A link has to be a web address starting with https:// or http://.',
        ];
    }
}
