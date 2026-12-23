@use('App\Enums\DeliveryMethod')

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Shipping labels') }}</title>
    <style>
        @page { margin: 24px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #000; margin: 0; }
        p { margin: 0; }
        .sheet { width: 100%; border-collapse: collapse; table-layout: fixed; }
        /* Dashed lines to cut along. The height fits eight labels on an A4 page; a long order gets a taller one. */
        .sheet td { width: 50%; height: 176px; padding: 10px 12px; vertical-align: top; border: 1px dashed #737373; overflow-wrap: anywhere; }
        .code { font-size: 15px; font-weight: bold; letter-spacing: 1px; }
        .small { font-size: 8px; color: #404040; }
        .name { font-size: 12px; font-weight: bold; margin-top: 6px; }
        .lines { white-space: pre-line; }
        .items { margin-top: 6px; padding-top: 5px; border-top: 1px solid #a3a3a3; font-size: 9px; }
    </style>
</head>
<body>
    {{-- Tables of eight keep dompdf's memory use low, as in the order list. --}}
    @foreach ($orders->chunk(8) as $page)
        <table class="sheet">
            @foreach ($page->chunk(2) as $row)
                <tr>
                    @foreach ($row as $order)
                        <td>
                            <p class="code">{{ $order->code }}</p>
                            <p class="small">{{ __('From :store', ['store' => $batch->store->name]) }} · {{ $batch->title }}</p>
                            <p class="name">{{ $order->customer_name }}</p>
                            <p>+{{ $order->customer_whatsapp }}</p>
                            @if ($order->delivery_method === DeliveryMethod::Pickup)
                                <p>{{ __('Picked up by the buyer') }}</p>
                            @else
                                <p class="lines">{{ $order->shipping_address }}</p>
                            @endif
                            <div class="items">
                                @foreach ($order->items->filter(fn ($item) => $item->availableQty() > 0) as $item)
                                    <p>&#9744; {{ $item->availableQty() }} × {{ $item->item_name }}</p>
                                @endforeach
                            </div>
                        </td>
                    @endforeach
                    @if ($row->count() === 1)
                        <td></td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endforeach
</body>
</html>
