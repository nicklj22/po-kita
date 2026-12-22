<x-layouts::app :title="__('Edit batch')">
    <div class="w-full max-w-lg">
        <flux:heading size="xl" level="1">{{ __('Edit batch') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('Orders already placed keep the down payment they were placed with.') }}</flux:subheading>

        @if (session('status'))
            <flux:callout icon="check-circle" class="mb-6" :heading="session('status')" />
        @endif

        @include('batches.form')
    </div>
</x-layouts::app>
