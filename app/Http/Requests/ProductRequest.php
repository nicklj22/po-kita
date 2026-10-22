<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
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
        $product = $this->route('product');
        $variantIds = $product instanceof Product ? $product->variants()->pluck('id')->all() : [];

        return [
            'name' => ['required', 'string', 'max:100'],
            'price' => ['required', 'integer', 'min:1', 'max:100000000'],
            'quota' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'variants' => ['array', 'max:20'],
            'variants.*.id' => ['nullable', 'integer', Rule::in($variantIds)],
            'variants.*.name' => ['required', 'string', 'max:50', 'distinct:ignore_case'],
            'variants.*.extra_price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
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
            'name' => __('product name'),
            'variants.*.id' => __('variant'),
            'variants.*.name' => __('variant name'),
            'variants.*.extra_price' => __('extra price'),
        ];
    }
}
