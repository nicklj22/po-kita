@php
    $back = $batch ? route('batches.public', $batch) : route('stores.public', $store);
@endphp

<x-layouts::public
    :title="__('Report :name', ['name' => $batch->title ?? $store->name])"
    :description="__('Tell the PO-Kita admins about a problem with this seller.')"
    :indexable="false"
>
    <div class="space-y-6">
        <x-store-header :store="$store" />

        @if (session('reported'))
            <div class="space-y-3" role="status">
                <flux:heading size="xl" level="1">{{ __('Report sent') }}</flux:heading>
                <flux:text>{{ __('An admin will read it and contact you if they need to know more. The seller is not told who sent it.') }}</flux:text>
                <flux:button class="h-11!" :href="$back">{{ $batch ? __('Back to the PO') : __('Back to the store') }}</flux:button>
            </div>
        @else
            <div class="space-y-1">
                <flux:heading size="xl" level="1">{{ __('Report :name', ['name' => $batch->title ?? $store->name]) }}</flux:heading>
                <flux:text>{{ __('Use this if you suspect fraud, or if a paid order does not arrive and the seller does not answer. For questions about your order, contact the seller first.') }}</flux:text>
            </div>

            <form method="POST" action="{{ route('stores.report', $store) }}" class="space-y-6">
                @csrf
                <input type="hidden" name="batch" value="{{ $batch?->slug }}">

                <flux:textarea
                    name="reason"
                    :label="__('What happened?')"
                    :description="__('Add your order code if you have one. Up to 255 characters.')"
                    rows="4"
                    maxlength="255"
                    required
                >{{ old('reason') }}</flux:textarea>

                <flux:input
                    name="reporter_contact"
                    :label="__('Your WhatsApp number or email')"
                    :description="__('Only the PO-Kita admins see this.')"
                    :value="old('reporter_contact')"
                    maxlength="255"
                    required
                />

                <div class="flex flex-wrap items-center gap-3">
                    <flux:button type="submit" variant="primary" class="h-11!">{{ __('Send report') }}</flux:button>
                    <flux:button variant="ghost" class="h-11!" :href="$back">{{ __('Cancel') }}</flux:button>
                </div>
            </form>
        @endif
    </div>
</x-layouts::public>
