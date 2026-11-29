<?php

namespace App\Http\Requests\Auth;

use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends RecoveryRequest
{
    protected $redirectRoute = 'password.reset';

    protected function getRedirectUrl(): string
    {
        return $this->routeIs('invitation.*') ? route('invitation.show') : parent::getRedirectUrl();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'password' => ['required', 'string', 'max:128', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'token.*' => 'authui.invalid_link', 'password.*' => 'authui.password_rules'];
    }
}
