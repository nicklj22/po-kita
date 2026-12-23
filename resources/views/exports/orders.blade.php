<x-exports.layout :title="__('Orders')" :batch="$batch">
    @if ($orders->isEmpty())
        <p>{{ __('No orders match these filters.') }}</p>
    @else
        {{-- dompdf needs about 750 MB for 1,000 orders in one table, and about 250 MB in tables of 50. --}}
        @foreach ($orders->chunk(50) as $chunk)
            <table>
                <thead>
                    <tr>
                        <th>{{ __('Order') }}</th>
                        <th>{{ __('Buyer') }}</th>
                        <th>{{ __('Address') }}</th>
                        <th>{{ __('Items') }}</th>
                        <th class="num">{{ __('Shipping') }}</th>
                        <th class="num">{{ __('Total') }}</th>
                        <th class="num">{{ __('Paid') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('Tracking number') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($chunk as $order)
                        <tr>
                            <td>{{ $order->code }}<br>{{ $order->created_at?->format('j M Y, H:i') }}</td>
                            <td class="wrap">{{ $order->customer_name }}<br>{{ $order->customer_whatsapp }}</td>
                            <td class="lines wrap">{{ $order->shipping_address ?? $order->delivery_method->label() }}</td>
                            <td class="wrap">
                                @foreach ($order->items->filter(fn ($item) => $item->availableQty() > 0) as $item)
                                    {{ $item->item_name }} x{{ $item->availableQty() }}@unless ($loop->last)<br>@endunless
                                @endforeach
                            </td>
                            <td class="num">{{ $order->shipping_fee === null ? __('Not set yet') : rupiah($order->shipping_fee) }}</td>
                            <td class="num">{{ rupiah($order->total()) }}</td>
                            <td class="num">{{ rupiah($order->amountKept()) }}</td>
                            <td>{{ $order->paymentLabel() }}<br>{{ $order->fulfillment_status->label() }}</td>
                            <td>{{ $order->tracking_number }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endif
</x-exports.layout>
