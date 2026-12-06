<?php

namespace App\Http\Requests;

use App\Services\Catalog\MetadataSheet;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A metadata sheet as the payee confirms it. Whose agreement it is and
 * which tracks it has to name is decided by the controller, from the
 * user's own memberships.
 */
class MetadataSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'confirmed' => ['accepted'],
            'tracks' => ['required', 'array', 'max:200'],
            'tracks.*.track_id' => ['required', 'integer', 'distinct'],
            'tracks.*.writers' => ['required', 'array', 'min:1', 'max:20'],
            'tracks.*.writers.*.name' => ['required', 'string', 'max:255'],
            'tracks.*.writers.*.role' => ['required', Rule::in(MetadataSheet::ROLES)],
            'tracks.*.writers.*.share' => ['required', 'numeric', 'gt:0', 'max:100'],
            'tracks.*.writers.*.ipi' => ['nullable', 'string', 'max:20'],
            'tracks.*.writers.*.society' => ['nullable', 'string', 'max:60'],
            'tracks.*.writers.*.publisher' => ['nullable', 'string', 'max:255'],
            'tracks.*.samples' => ['nullable', 'array', 'max:20'],
            'tracks.*.samples.*.what' => ['required', 'string', 'max:500'],
            'tracks.*.samples.*.link' => ['nullable', 'string', 'max:1000', 'url:https,http'],
            'tracks.*.samples.*.cleared' => ['required', 'boolean'],
            'tracks.*.cover' => ['required', 'boolean'],
            'tracks.*.cover_title' => ['nullable', 'required_if:tracks.*.cover,true', 'string', 'max:255'],
            'tracks.*.cover_writers' => ['nullable', 'required_if:tracks.*.cover,true', 'string', 'max:500'],
            'tracks.*.ai_recording' => ['required', Rule::in(MetadataSheet::AI_USE)],
            'tracks.*.ai_composition' => ['required', Rule::in(MetadataSheet::AI_USE)],
            'tracks.*.ai_lyrics' => ['required', Rule::in(MetadataSheet::AI_USE)],
            'tracks.*.explicit' => ['nullable', Rule::in(['explicit', 'clean'])],
            'tracks.*.language' => ['nullable', 'string', 'max:8'],
            'tracks.*.lyrics' => ['nullable', 'string', 'max:50000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirmed.accepted' => 'Tick that the sheet is complete and correct.',
            'tracks.*.writers.required' => 'Name at least one writer.',
            'tracks.*.ai_recording.required' => 'Say how AI was used.',
            'tracks.*.ai_composition.required' => 'Say how AI was used.',
            'tracks.*.ai_lyrics.required' => 'Say how AI was used.',
            'tracks.*.cover_title.required_if' => 'Name the original song.',
            'tracks.*.cover_writers.required_if' => 'Name who wrote the original song.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tracks.*.writers.*.name' => 'name',
            'tracks.*.writers.*.role' => 'role',
            'tracks.*.writers.*.share' => 'share',
            'tracks.*.samples.*.what' => 'description',
            'tracks.*.samples.*.link' => 'link',
        ];
    }

    /**
     * The shares of the writers of a track make the whole of it.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->input('tracks', []) as $position => $track) {
                $total = array_sum(array_map(fn (array $writer): float => (float) $writer['share'], $track['writers']));

                if (abs($total - 100) > 0.01) {
                    $validator->errors()->add("tracks.{$position}.writers", 'The shares of the writers have to add up to 100 %; they add up to '.rtrim(rtrim(number_format($total, 2, '.', ''), '0'), '.').' %.');
                }
            }
        }];
    }
}
