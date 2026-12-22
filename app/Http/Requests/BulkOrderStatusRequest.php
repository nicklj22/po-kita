<?php

namespace App\Http\Requests;

use App\Enums\FulfillmentStatus;
use App\Models\Batch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkOrderStatusRequest extends FormRequest
{
    /**
     * Bulk moves go forward one step; cancelling stays a one-order action.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Batch $batch */
        $batch = $this->route('batch');

        return [
            'orders' => ['required', 'array', 'max:100'],
            'orders.*' => ['integer', 'distinct', Rule::exists('orders', 'id')->where('batch_id', $batch->id)],
            'status' => ['required', Rule::enum(FulfillmentStatus::class)->only([
                FulfillmentStatus::Processing,
                FulfillmentStatus::Ready,
                FulfillmentStatus::Shipped,
                FulfillmentStatus::PickedUp,
                FulfillmentStatus::Completed,
            ])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'orders.required' => __('Select at least one order.'),
            'orders.*.exists' => __('Some of the selected orders are not in this batch.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status' => __('new status'),
        ];
    }
}
