<?php

namespace App\Http\Requests\Admin;

use App\Services\TalentVisitStatsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The admin visit statistics' range (ADR-AV): 7d · 30d · 90d · 365d · all — plus,
 * on the dashboard, an optional `talent` id to narrow the overall view to one talent.
 */
class TalentStatsRequest extends FormRequest
{
    /**
     * Gated by the route (can:moderate-content).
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
            'range' => ['nullable', Rule::in(array_keys(TalentVisitStatsService::RANGES))],
            'talent' => ['nullable', 'integer'],
        ];
    }

    /**
     * The requested range, defaulting to the last 30 days.
     */
    public function range(): string
    {
        return (string) ($this->validated('range') ?? '30d');
    }
}
