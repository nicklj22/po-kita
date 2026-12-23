<?php

namespace App\Http\Requests;

use App\Enums\DeliveryMethod;
use App\Models\Batch;
use App\Models\Order;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'customer_whatsapp' => ['required', 'string', 'regex:'.Order::WHATSAPP_NUMBER],
            'customer_email' => ['nullable', 'string', 'email', 'max:255'],
            'delivery_method' => ['required', Rule::enum(DeliveryMethod::class)->only($this->deliveryMethods())],
            'shipping_address' => ['exclude_unless:delivery_method,shipping', 'required', 'string', 'max:500'],
            'shown_total' => ['nullable', 'integer', 'min:0'],
            'shown_down_payment' => ['nullable', 'integer', 'min:0'],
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
            'delivery_method' => __('delivery method'),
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
            'customer_whatsapp.regex' => __('Enter a complete WhatsApp number, such as 081234567890.'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['delivery_method' => ($this->deliveryMethods()[0] ?? DeliveryMethod::Shipping)->value]);

        $this->merge([
            'customer_whatsapp' => is_string($this->input('customer_whatsapp')) ? whatsapp_number($this->input('customer_whatsapp')) : null,
            'customer_email' => is_string($this->input('customer_email')) ? Str::lower($this->input('customer_email')) : null,
        ]);
    }

    /**
     * @return array<int, array{product_id: int, variant_id: int|null, qty: int}>
     */
    public function cartItems(): array
    {
        return $this->mergedItems($this->safe()->array('items'));
    }

    /**
     * The same item sent twice is one line, so its quantities are added up before the limit is checked.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && collect($this->mergedItems($this->array('items')))->max('qty') > 99) {
                $validator->errors()->add('items', __('You can order at most 99 of one item.'));
            }
        }];
    }

    /**
     * @param  array<mixed>  $items
     * @return list<array{product_id: int, variant_id: int|null, qty: int}>
     */
    private function mergedItems(array $items): array
    {
        return array_values(collect($items)
            ->map(fn (array $item) => [
                'product_id' => (int) $item['product_id'],
                'variant_id' => isset($item['variant_id']) ? (int) $item['variant_id'] : null,
                'qty' => (int) $item['qty'],
            ])
            ->groupBy(fn (array $item) => $item['product_id'].'-'.$item['variant_id'])
            ->map(fn ($lines) => [...$lines->firstOrFail(), 'qty' => (int) $lines->sum('qty')])
            ->all());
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
     * The down payment the checkout page showed, for the same comparison.
     */
    public function shownDownPayment(): ?int
    {
        $downPayment = $this->validated('shown_down_payment');

        return $downPayment === null ? null : (int) $downPayment;
    }

    /**
     * @return array<string, mixed>
     */
    public function customer(): array
    {
        return $this->safe()->only(['customer_name', 'customer_whatsapp', 'customer_email', 'delivery_method', 'shipping_address']);
    }

    /**
     * @return list<DeliveryMethod>
     */
    private function deliveryMethods(): array
    {
        /** @var Batch $batch */
        $batch = $this->route('batch');

        return $batch->deliveryMethods();
    }
}
