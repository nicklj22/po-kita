<x-layouts::app :title="__('Edit batch')">
    <div class="col-lg-8 col-xl-6">
        <h1>{{ __('Edit batch') }}</h1>
        <p class="text-body-secondary mb-4">{{ __('Orders already placed keep the down payment they were placed with.') }}</p>

        @if (session('status'))
            <x-notice icon="check-circle" class="mb-4" :heading="session('status')" />
        @endif

        @include('batches.form')
    </div>
</x-layouts::app>
