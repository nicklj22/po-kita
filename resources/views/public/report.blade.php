@php
    $back = $batch ? route('batches.public', $batch) : route('stores.public', $store);
@endphp

<x-layouts::public
    :title="__('Report :name', ['name' => $batch->title ?? $store->name])"
    :description="__('Tell the PO-Kita admins about a problem with this seller.')"
    :indexable="false"
>
    <x-slot:hero>
        <div class="vstack gap-3 px-2 px-lg-4 py-4">
            <x-store-header :store="$store" />
            <h1 class="display-5 fw-bold text-break">{{ session('reported') ? __('Report sent') : __('Report :name', ['name' => $batch->title ?? $store->name]) }}</h1>
        </div>
    </x-slot:hero>

    <div class="row justify-content-center">
        <div class="col-lg-7">
            @if (session('reported'))
                <div class="card" role="status">
                    <div class="card-body vstack gap-3 align-items-start">
                        <p>{{ __('An admin will read it and contact you if they need to know more. The seller is not told who sent it.') }}</p>
                        <a href="{{ $back }}" class="btn btn-light">{{ $batch ? __('Back to the PO') : __('Back to the store') }}</a>
                    </div>
                </div>
            @else
                <form method="POST" action="{{ route('stores.report', $store) }}" class="card">
                    @csrf
                    <input type="hidden" name="batch" value="{{ $batch?->slug }}">

                    <div class="card-body vstack gap-4">
                        <p>{{ __('Use this if you suspect fraud, or if a paid order does not arrive and the seller does not answer. For questions about your order, contact the seller first.') }}</p>

                        <x-textarea
                            name="reason"
                            :label="__('What happened?')"
                            :hint="__('Add your order code if you have one. Up to 255 characters.')"
                            rows="4"
                            maxlength="255"
                            required
                        >{{ old('reason') }}</x-textarea>

                        <x-input
                            name="reporter_contact"
                            :label="__('Your WhatsApp number or email')"
                            :hint="__('Only the PO-Kita admins see this.')"
                            :value="old('reporter_contact')"
                            maxlength="255"
                            required
                        />

                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary">{{ __('Send report') }}</button>
                            <a href="{{ $back }}" class="btn btn-link">{{ __('Cancel') }}</a>
                        </div>
                    </div>
                </form>
            @endif
        </div>
    </div>
</x-layouts::public>
