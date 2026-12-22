<x-layouts::app :title="__('New batch')">
    <div class="col-lg-8 col-xl-6">
        <h1>{{ __('New batch') }}</h1>
        <p class="text-body-secondary mb-4">{{ __('The batch stays a draft until you open it, so you can add products first.') }}</p>

        @include('batches.form', ['batch' => null])
    </div>
</x-layouts::app>
