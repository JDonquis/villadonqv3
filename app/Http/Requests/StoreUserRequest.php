<?php

namespace App\Http\Requests;

use App\Enums\UserTypeEnum;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function prepareForValidation(): void
    {
        $nullableFields = [
            'phone_number',
            'address',
            'photo',
        ];

        $data = $this->all();
        foreach ($nullableFields as $field) {
            if (! array_key_exists($field, $data)) {
                $this->merge([$field => null]);
            }
        }

        if (is_string($this->input('email'))) {
            $this->merge(['email' => trim($this->input('email'))]);
        }

        if (is_string($this->input('ci'))) {
            $this->merge(['ci' => trim($this->input('ci'))]);
        }
    }

    public function rules(): array
    {
        return [
            'type_user_id' => ['required', 'integer', 'exists:type_users,id', Rule::in([UserTypeEnum::Administrator->value])], // Permitir solo el tipo de usuario "Administrador"
            'ci' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:50'],
            'last_name' => ['required', 'string', 'max:50'],
            'email' => ['required', 'string', 'max:100', 'email'],
            'phone_number' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:100'],
            // 'photo' => ['nullable', 'string', 'max:100'],
            'is_admin' => ['required', 'boolean'],
            'modules' => ['nullable', 'array'],
            'modules.*' => ['integer', 'exists:modules,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $email = (string) $this->input('email');
            $ci = (string) $this->input('ci');

            if ($email === '' || $ci === '') {
                return;
            }

            $userByEmail = User::where('email', $email)->first();
            $userByCi = User::where('ci', $ci)->first();

            if (! $userByEmail && ! $userByCi) {
                return;
            }

            if ($userByEmail && $userByCi) {
                if ((int) $userByEmail->id === (int) $userByCi->id) {
                    return;
                }

                $validator->errors()->add('ci', sprintf(
                    'El correo %s pertenece a %s %s con cédula %s. La cédula %s pertenece a otro usuario (%s).',
                    $userByEmail->email,
                    $userByEmail->name,
                    $userByEmail->last_name,
                    $userByEmail->ci,
                    $userByCi->ci,
                    $userByCi->email
                ));

                return;
            }

            if ($userByEmail) {
                $validator->errors()->add('ci', sprintf(
                    'El correo %s ya pertenece a %s %s (%s) con cédula %s. Para otorgarle permisos administrativos, usa esa misma cédula.',
                    $userByEmail->email,
                    $userByEmail->name,
                    $userByEmail->last_name,
                    $this->typeLabel($userByEmail),
                    $userByEmail->ci
                ));

                return;
            }

            $validator->errors()->add('ci', sprintf(
                'La cédula %s ya pertenece a otro usuario (%s).',
                $userByCi->ci,
                $userByCi->email
            ));
        });
    }

    private function typeLabel(User $user): string
    {
        return match ((int) $user->type_user_id) {
            UserTypeEnum::Administrator->value => 'Administrador',
            UserTypeEnum::Representative->value => 'Representante',
            UserTypeEnum::Teacher->value => 'Profesor',
            default => 'Usuario',
        };
    }
}
