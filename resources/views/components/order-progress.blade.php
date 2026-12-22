@use('App\Enums\DeliveryMethod')
@use('App\Enums\FulfillmentStatus')
@use('App\Enums\PaymentStatus')
@props(['order'])

@php
    $steps = [FulfillmentStatus::Pending, FulfillmentStatus::Processing, FulfillmentStatus::Ready, $order->delivery_method === DeliveryMethod::Pickup ? FulfillmentStatus::PickedUp : FulfillmentStatus::Shipped, FulfillmentStatus::Completed];
    $current = array_search($order->fulfillment_status, $steps, true);
@endphp

{{-- A cancelled or expired order has no place in the steps; its badge says so. --}}
@if ($current !== false && $order->payment_status !== PaymentStatus::Expired)
    <ol class="steps" aria-label="{{ __('Order progress') }}">
        @foreach ($steps as $index => $step)
            <li @class(['done' => $index <= $current, 'fw-bold' => $index === $current]) @if ($index === $current) aria-current="step" @endif>
                <span aria-hidden="true">
                    @if ($index <= $current)
                        <i class="bi bi-check-lg"></i>
                    @endif
                </span>
                {{ $step->label() }}
            </li>
        @endforeach
    </ol>
@endif
