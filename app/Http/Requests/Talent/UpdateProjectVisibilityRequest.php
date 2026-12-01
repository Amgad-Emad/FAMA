<?php

namespace App\Http\Requests\Talent;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Change who can see a project (ADR-AT): draft · link · public. Any owner may
 * (ProjectPolicy::update); the change itself goes through
 * TalentProjectService::setVisibility().
 */
class UpdateProjectVisibilityRequest extends FormRequest
{
    /**
     * Only an owner (creator or accepted co-owner).
     */
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project
            && Gate::forUser($this->user('talent'))->allows('update', $project);
    }

    /**
     * One of the three states.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'visibility' => ['required', 'string', Rule::in(Project::VISIBILITIES)],
        ];
    }
}
