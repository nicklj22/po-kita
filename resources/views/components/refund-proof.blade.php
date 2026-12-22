{{-- The upload that every refund needs, in the dialog of a cancelled order and on the page of an overpaid one. --}}
<x-file-input
    name="proof"
    accept="image/jpeg,image/png,image/webp,application/pdf"
    :label="__('Proof of the refund')"
    :hint="__('A screenshot, photo, or PDF of the transfer, up to 2 MB. The buyer can see it.')"
    required
/>
