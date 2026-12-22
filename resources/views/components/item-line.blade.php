@props(['item'])

{{-- An ordered item with its price. Pieces the seller could not buy are named and no longer counted. --}}
<div>
    <p>{{ $item->item_name }}</p>
    <p class="small font-monospace text-body-secondary">{{ $item->availableQty() }} × {{ rupiah($item->unit_price) }}</p>
    @if ($item->unavailable_qty > 0)
        <p class="small fw-bold">{{ trans_choice('{1} 1 piece is not available|[2,*] :count pieces are not available', $item->unavailable_qty) }}</p>
    @endif
</div>
<p class="flex-shrink-0 font-monospace">{{ rupiah($item->total()) }}</p>
