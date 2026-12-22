@props(['item'])

{{-- An ordered item with its price. Pieces the seller could not buy are named and no longer counted. --}}
<div class="min-w-0">
    <flux:text variant="strong">{{ $item->item_name }}</flux:text>
    <flux:text class="tabular-nums">{{ $item->availableQty() }} × {{ rupiah($item->unit_price) }}</flux:text>
    @if ($item->unavailable_qty > 0)
        <flux:text variant="strong">{{ trans_choice('{1} 1 piece is not available|[2,*] :count pieces are not available', $item->unavailable_qty) }}</flux:text>
    @endif
</div>
<flux:text variant="strong" class="shrink-0 tabular-nums">{{ rupiah($item->total()) }}</flux:text>
