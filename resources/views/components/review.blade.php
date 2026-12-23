@props(['review'])

{{-- One review as everyone may see it, so never with the buyer's full name or order code. --}}
<div class="vstack gap-1">
    <x-rating :rating="$review->rating" class="fw-bold" />
    @if ($review->comment !== null)
        <p class="text-break text-pre-line">{{ $review->comment }}</p>
    @endif
    <p class="small text-body-secondary text-break">{{ $review->order->shortCustomerName() }} · {{ $review->order->batch->title }} · <span class="text-nowrap">{{ $review->created_at->translatedFormat('j M Y') }}</span></p>
</div>
