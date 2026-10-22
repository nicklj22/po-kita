<x-layouts::app :title="__('New batch')">
    <div class="w-full max-w-lg">
        <flux:heading size="xl" level="1">{{ __('New batch') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('The batch stays a draft until you open it, so you can add products first.') }}</flux:subheading>

        @include('batches.form', ['batch' => null])
    </div>
</x-layouts::app>
