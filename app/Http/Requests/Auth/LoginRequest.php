<?php

namespace App\Http\Requests\Auth;

class LoginRequest extends RecoveryRequest
{
    protected $redirectRoute = 'login';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'password' => ['required', 'string', 'max:512']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'password.*' => 'authui.invalid_credentials'];
    }
}
