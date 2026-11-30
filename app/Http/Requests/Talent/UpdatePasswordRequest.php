<?php

namespace App\Http\Requests\Talent;

use App\Models\Talent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Set or change the signed-in talent's password (Edit profile → Password).
 * A Google-only talent (no password yet) SETS one with no current password;
 * a talent who has one must give it to change it. New-password rules match
 * registration (required · Password::defaults() · confirmed).
 */
class UpdatePasswordRequest extends FormRequest
{
    /**
     * The talent guard already gates the route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Current password only when the talent already has one, checked against
     * the TALENT guard (the default guard is admin).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_password' => $this->hasPassword() ? ['required', 'current_password:talent'] : ['prohibited'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * The registration page's friendly copy for the same rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        // Only what Password::defaults() enforces (min 8) — not the registration copy.
        $password = __('Use at least 8 characters.');

        return [
            'current_password.required' => __('Enter your current password.'),
            'current_password.current_password' => __('That isn’t your current password.'),
            'password.required' => $password,
            'password.min' => $password,
            'password.confirmed' => __("The passwords don't match."),
        ];
    }

    /**
     * Whether the signed-in talent already has a password.
     */
    public function hasPassword(): bool
    {
        $talent = $this->user('talent');

        return $talent instanceof Talent && filled($talent->password);
    }
}
