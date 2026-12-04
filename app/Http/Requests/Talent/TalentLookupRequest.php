<?php

namespace App\Http\Requests\Talent;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The nav "find a talent" search box (ADR-AU): one free-text field that may be
 * a name, @username, Fama link, social link, skill, speciality or place.
 */
class TalentLookupRequest extends FormRequest
{
    /**
     * Anyone who reaches the route (auth:talent) may search.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * The raw search text (empty string when absent).
     */
    public function term(): string
    {
        return (string) ($this->validated('q') ?? '');
    }
}
