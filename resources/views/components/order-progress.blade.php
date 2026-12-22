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
    <ol class="grid grid-cols-5" aria-label="{{ __('Order progress') }}">
        @foreach ($steps as $index => $step)
            <li class="relative flex flex-col items-center gap-1.5 text-center" @if ($index === $current) aria-current="step" @endif>
                @unless ($loop->first)
                    <span @class(['absolute top-3.5 -left-1/2 h-0.5 w-full', 'bg-brand' => $index <= $current, 'bg-zinc-200 dark:bg-zinc-600' => $index > $current]) aria-hidden="true"></span>
                @endunless
                <span @class([
                    'relative z-10 flex size-7 items-center justify-center rounded-full border-2',
                    'border-brand bg-brand text-zinc-800' => $index <= $current,
                    'border-zinc-300 bg-white dark:border-zinc-500 dark:bg-zinc-800' => $index > $current,
                ]) aria-hidden="true">
                    @if ($index < $current || $step === FulfillmentStatus::Completed && $index === $current)
                        <flux:icon.check variant="micro" />
                    @elseif ($index === $current)
                        <span class="size-2 rounded-full bg-zinc-800"></span>
                    @endif
                </span>
                <span @class(['px-1.5 text-xs leading-tight', 'font-bold text-zinc-800 dark:text-white' => $index === $current, 'text-zinc-600 dark:text-zinc-300' => $index !== $current])>{{ $step->label() }}</span>
            </li>
        @endforeach
    </ol>
@endif
