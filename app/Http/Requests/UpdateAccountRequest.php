<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccountRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'currentPassword' => ['required', 'string', 'current_password:sanctum'],
            'password' => ['nullable', 'string', 'min:8', 'max:255', 'confirmed'],
        ];
    }

    /**
     * The panel shows these to the parents as they are.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'Esse e-mail não parece válido.',
            'email.unique' => 'Esse e-mail já está em uso.',
            'currentPassword.required' => 'Digite a senha atual para salvar.',
            'currentPassword.current_password' => 'A senha atual está incorreta.',
            'password.min' => 'A nova senha precisa ter pelo menos 8 caracteres.',
            'password.confirmed' => 'A confirmação não bate com a nova senha.',
        ];
    }

    /**
     * The front sends camelCase; Laravel's "confirmed" rule looks for password_confirmation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('passwordConfirmation')) {
            $this->merge(['password_confirmation' => $this->input('passwordConfirmation')]);
        }
    }
}
