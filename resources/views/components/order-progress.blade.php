@use('App\Enums\FulfillmentStatus')
@props(['order'])

@php
    $steps = [FulfillmentStatus::Pending, FulfillmentStatus::Processing, FulfillmentStatus::Ready, FulfillmentStatus::Shipped, FulfillmentStatus::Completed];
    $current = array_search($order->fulfillment_status, $steps, true);
@endphp

{{-- A cancelled order has no place in the steps; its badge says so. --}}
@if ($current !== false)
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
