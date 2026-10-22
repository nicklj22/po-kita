<x-exports.layout :title="__('Recap')" :batch="$batch">
    @if ($recap->isEmpty())
        <p>{{ __('No orders with a payment received yet.') }}</p>
    @else
        <p>{{ __('Orders with the down payment or the full amount received. Unpaid, cancelled, and refunded orders are not counted.') }}</p>

        <table>
            <thead>
                <tr>
                    <th>{{ __('Item') }}</th>
                    <th class="num">{{ __('Quantity') }}</th>
                    <th class="num">{{ __('Value') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($recap as $product)
                    <tr class="group">
                        <td>{{ $product['product']->name }}</td>
                        <td class="num">{{ $product['qty'] }}</td>
                        <td class="num">{{ rupiah($product['total']) }}</td>
                    </tr>
                    @foreach ($product['lines'] as $line)
                        <tr class="line">
                            <td>{{ $line['name'] }}</td>
                            <td class="num">{{ $line['qty'] }}</td>
                            <td class="num">{{ rupiah($line['total']) }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>{{ __('Total') }}</td>
                    <td class="num">{{ $recap->sum('qty') }}</td>
                    <td class="num">{{ rupiah($recap->sum('total')) }}</td>
                </tr>
            </tfoot>
        </table>
    @endif
</x-exports.layout>
