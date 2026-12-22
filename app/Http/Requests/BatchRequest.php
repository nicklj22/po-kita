<?php

namespace App\Http\Requests;

use App\Enums\DpType;
use App\Models\Batch;
use App\Models\OldLink;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BatchRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:100'],
            'slug' => [
                'required',
                'string',
                'max:60',
                Rule::unique(Batch::class)->ignore($this->route('batch')),
                // Another batch's earlier link still leads its buyers there, so it cannot be taken over.
                Rule::unique(OldLink::class)->whereNotNull('batch_id')->whereNot('batch_id', $this->route('batch')->id ?? 0),
            ],
            // MySQL TIMESTAMP columns hold only 1970 to January 2038, so a mistyped year cannot reach the database.
            'opens_at' => ['required', 'date', 'after:2000-01-01'],
            'closes_at' => ['required', 'date', 'after:opens_at', 'before:2038-01-01'],
            'dp_type' => ['required', Rule::enum(DpType::class)],
            'dp_value' => [
                'exclude_if:dp_type,none',
                'required',
                'integer',
                'min:1',
                $this->input('dp_type') === DpType::Percent->value ? 'max:100' : 'max:100000000',
            ],
            'payment_window_hours' => ['nullable', 'integer', 'min:1', 'max:168'],
            'allow_shipping' => ['boolean', 'accepted_if:allow_pickup,false'],
            'flat_shipping_fee' => ['exclude_if:allow_shipping,false', 'nullable', 'integer', 'min:0', 'max:10000000'],
            'allow_pickup' => ['boolean'],
            'pickup_location' => ['exclude_if:allow_pickup,false', 'required', 'string', 'max:200'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'slug' => __('batch link'),
            'opens_at' => __('opening time'),
            'closes_at' => __('closing time'),
            'dp_type' => __('down payment'),
            'dp_value' => __('down payment amount'),
            'payment_window_hours' => __('time to pay'),
            'flat_shipping_fee' => __('shipping fee'),
            'pickup_location' => __('pickup place and time'),
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'allow_shipping.accepted_if' => __('Choose shipping, pickup, or both.'),
            'opens_at.after' => __('Check the year of the opening time.'),
            'closes_at.before' => __('Check the year of the closing time.'),
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'allow_shipping' => $this->boolean('allow_shipping', true),
            'allow_pickup' => $this->boolean('allow_pickup'),
            'slug' => Str::slug($this->string('slug')->value() ?: Str::limit($this->string('title')->value(), 60, '')),
        ]);
    }
}
