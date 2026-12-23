<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReviewRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['comment' => __('comment')];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_fill_keys(['rating.required', 'rating.integer', 'rating.between'], __('Choose a rating from 1 to 5.'));
    }

    protected function prepareForValidation(): void
    {
        // A browser sends a line break as two characters but counts one, so a full comment would be refused as too long.
        if (is_string($this->input('comment'))) {
            $this->merge(['comment' => str_replace("\r\n", "\n", $this->input('comment'))]);
        }
    }
}
