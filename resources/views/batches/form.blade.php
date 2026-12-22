@php
    $dpType = old('dp_type', $batch?->dp_type->value ?? \App\Enums\DpType::None->value);
    $opensAt = old('opens_at', ($batch?->opens_at ?? now())->format('Y-m-d\TH:i'));
    $closesAt = old('closes_at', $batch?->closes_at->format('Y-m-d\TH:i'));
@endphp

<form
    method="POST"
    action="{{ $batch ? route('batches.update', $batch) : route('batches.store') }}"
    class="space-y-6"
    x-data="{ dpType: @js($dpType) }"
>
    @csrf
    @if ($batch)
        @method('PUT')
    @endif

    <flux:input name="title" :label="__('Title')" :value="old('title', $batch?->title)" required autofocus />

    <flux:input
        name="slug"
        :label="__('Batch link')"
        :description="$batch
            ? __('Buyers order at :url. Links you already shared keep working if you change it.', ['url' => route('batches.public', $batch)])
            : __('The end of your order link, :base/your-batch. Leave it empty to use the title.', ['base' => url('po')])"
        :value="old('slug', $batch?->slug)"
    />

    <div class="grid gap-6 sm:grid-cols-2">
        <flux:input type="datetime-local" name="opens_at" :label="__('Opens at (WIB)')" :value="$opensAt" required />
        <flux:input type="datetime-local" name="closes_at" :label="__('Closes at (WIB)')" :value="$closesAt" required />
    </div>

    <flux:select name="dp_type" :label="__('Down payment')" x-model="dpType">
        @foreach (\App\Enums\DpType::cases() as $option)
            <flux:select.option :value="$option->value" :selected="$option->value === $dpType">{{ $option->label() }}</flux:select.option>
        @endforeach
    </flux:select>

    <div x-show="dpType !== 'none'">
        <flux:input.group
            name="dp_value"
            :label="__('Down payment amount')"
            :description="__('Buyers pay this when they order, and the rest when the goods are ready.')"
        >
            <flux:input type="number" name="dp_value" min="1" :value="old('dp_value', $batch?->dp_value ?: null)" />
            <flux:input.group.suffix>
                <span x-text="dpType === 'percent' ? '%' : 'rupiah'"></span>
            </flux:input.group.suffix>
        </flux:input.group>
    </div>

    <flux:input.group
        name="payment_window_hours"
        :label="__('Time to pay (optional)')"
        :description="__('An order that is not paid within this time expires, and its items go back on sale. Leave it empty for no limit. A change only counts for new orders.')"
    >
        <flux:input type="number" name="payment_window_hours" min="1" max="168" :value="old('payment_window_hours', $batch ? $batch->payment_window_hours : 24)" />
        <flux:input.group.suffix>{{ __('hours') }}</flux:input.group.suffix>
    </flux:input.group>

    <div class="flex gap-2">
        <flux:button variant="primary" type="submit" class="h-11!" data-test="save-batch-button">{{ __('Save') }}</flux:button>
        <flux:button variant="ghost" class="h-11!" :href="$batch ? route('batches.show', $batch) : route('batches.index')" wire:navigate>{{ __('Cancel') }}</flux:button>
    </div>
</form>
