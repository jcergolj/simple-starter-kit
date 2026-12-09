<?php

declare(strict_types=1);

namespace App\Features\UserManagement\Requests;

use App\Enums\RoleEnum;
use App\Http\Requests\AppFormRequest;
use App\Models\User;
use App\ValueObjects\EmailAddress;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends AppFormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($email = $this->input('email'))) {
            $this->merge(['email' => EmailAddress::from($email)->toString()]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->route('user')),
                Rule::unique(User::class, 'pending_email')->ignore($this->route('user')),
            ],
            'role' => [
                'sometimes',
                'required',
                Rule::enum(RoleEnum::class)
                    ->only($this->user()
                        ?->role
                        ->assignableRoles() ?? []),
            ],
        ];
    }
}
