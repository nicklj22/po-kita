<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethodType;
use App\Models\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PaymentMethodRequest extends FormRequest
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
        $paymentMethod = $this->route('payment_method');
        $hasQrisImage = $paymentMethod instanceof PaymentMethod && $paymentMethod->qris_image_path !== null;

        return [
            'type' => ['required', Rule::enum(PaymentMethodType::class)],
            'provider' => ['required', 'string', 'max:50'],
            'account_name' => ['required', 'string', 'max:100'],
            'account_number' => ['exclude_if:type,qris', 'required', 'string', 'max:50'],
            'qris_image' => ['exclude_unless:type,qris', Rule::requiredIf(! $hasQrisImage), 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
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
            'account_name' => __('account holder name'),
            'qris_image' => __('QRIS image'),
        ];
    }
}
