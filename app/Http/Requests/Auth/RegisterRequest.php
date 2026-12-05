<?php

namespace App\Http\Requests\Auth;

use App\Rules\ValidCnpj;
use App\Support\Cnpj;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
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
            'workshop_name' => ['required', 'string', 'min:2', 'max:120'],
            // Optional: many small shops still work as MEI or without a CNPJ of their own.
            'cnpj' => ['nullable', 'string', new ValidCnpj, 'unique:workshops,cnpj'],
            'phone' => ['nullable', 'string', 'regex:/^[1-9]{2}9?[2-9][0-9]{7}$/'],
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['required', 'string', 'email', 'max:120', 'unique:users,email'],
            // bcrypt only looks at the first 72 bytes: longer passwords would be silently truncated.
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)->letters()->numbers()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'workshop_name' => 'nome da oficina',
            'cnpj' => 'CNPJ',
            'phone' => 'telefone',
            'name' => 'nome',
            'email' => 'e-mail',
            'password' => 'senha',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => 'Informe o seu :attribute.',
            'workshop_name.required' => 'Informe o nome da oficina.',
            'min' => 'O :attribute precisa ter pelo menos :min caracteres.',
            'max' => 'O :attribute pode ter no máximo :max caracteres.',
            'email.email' => 'Informe um e-mail válido.',
            'email.unique' => 'Já existe uma conta com este e-mail.',
            'cnpj.unique' => 'Já existe uma oficina cadastrada com este CNPJ.',
            'phone.regex' => 'Informe o telefone com DDD, por exemplo (11) 98765-4321.',
            'password.required' => 'Escolha uma senha.',
            'password.confirmed' => 'A confirmação da senha não confere.',
            'password.min' => 'A senha precisa ter pelo menos :min caracteres.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $cnpj = $this->input('cnpj');
        $phone = $this->input('phone');

        $this->merge([
            'workshop_name' => is_string($this->input('workshop_name')) ? trim($this->input('workshop_name')) : $this->input('workshop_name'),
            // Stored as typed by no one: always the 14 normalized characters, or null when left blank.
            'cnpj' => is_string($cnpj) && trim($cnpj) !== '' ? Cnpj::normalize($cnpj) : null,
            'phone' => is_string($phone) && trim($phone) !== '' ? (string) preg_replace('/\D/', '', $phone) : null,
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
        ]);
    }
}
