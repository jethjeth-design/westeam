<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
        ];

        if ($this->user()?->role === 'customer') {
            $rules['avatar'] = ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
            $rules['remove_avatar'] = ['nullable', 'boolean'];
        }

        return $rules;
    }

    /**
     * Get custom validation messages for profile updates.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.image' => 'The profile picture must be a valid image file.',
            'avatar.mimes' => 'The profile picture must be a JPG, JPEG, PNG, or WEBP image.',
            'avatar.max' => 'The profile picture must not exceed 2 MB.',
        ];
    }
}
