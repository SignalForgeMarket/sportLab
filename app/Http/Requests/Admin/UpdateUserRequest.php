<?php

namespace App\Http\Requests\Admin;

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->profileRules($this->target()->id),
            'is_admin' => ['nullable', 'boolean'],
            'verified' => ['nullable', 'boolean'],
        ];
    }

    /**
     * An admin may not take the admin role away from themself: the app
     * would lock them out of this page.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->target()->is($this->user()) && ! $this->boolean('is_admin')) {
                    $validator->errors()->add('is_admin', __('You cannot remove your own admin role.'));
                }
            },
        ];
    }

    private function target(): User
    {
        /** @var User $user */
        $user = $this->route('user');

        return $user;
    }
}
