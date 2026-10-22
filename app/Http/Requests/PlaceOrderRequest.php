<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class PlaceOrderRequest extends FormRequest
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
            'items' => ['required', 'array', 'max:50'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'customer_name' => ['required', 'string', 'max:100'],
            'customer_whatsapp' => ['required', 'string', 'regex:/^628[0-9]{7,11}$/'],
            'customer_email' => ['nullable', 'string', 'email', 'max:255'],
            'shipping_address' => ['required', 'string', 'max:500'],
            'shown_total' => ['nullable', 'integer', 'min:0'],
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
            'customer_name' => __('name'),
            'customer_whatsapp' => __('WhatsApp number'),
            'customer_email' => __('email'),
            'shipping_address' => __('shipping address'),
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
            'customer_whatsapp.regex' => __('Enter a WhatsApp number that starts with 08 or +62.'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'customer_whatsapp' => whatsapp_number((string) $this->input('customer_whatsapp')),
            'customer_email' => $this->filled('customer_email') ? Str::lower((string) $this->input('customer_email')) : null,
        ]);
    }

    /**
     * @return array<int, array{product_id: int, variant_id: int|null, qty: int}>
     */
    public function cartItems(): array
    {
        return array_values(array_map(fn (array $item) => [
            'product_id' => (int) $item['product_id'],
            'variant_id' => isset($item['variant_id']) ? (int) $item['variant_id'] : null,
            'qty' => (int) $item['qty'],
        ], $this->safe()->array('items')));
    }

    /**
     * The total the checkout page showed. It only tells PlaceOrder whether a price changed; amounts come from the database.
     */
    public function shownTotal(): ?int
    {
        $total = $this->validated('shown_total');

        return $total === null ? null : (int) $total;
    }

    /**
     * @return array<string, mixed>
     */
    public function customer(): array
    {
        return $this->safe()->only(['customer_name', 'customer_whatsapp', 'customer_email', 'shipping_address']);
    }
}
