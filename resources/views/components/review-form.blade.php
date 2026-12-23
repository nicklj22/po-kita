@use('Illuminate\Support\Facades\URL')

@props(['order'])

@php
    $review = $order->review;
@endphp

{{-- The buyer writes a review and changes it later with the same form. --}}
<form method="POST" action="{{ URL::signedRoute('orders.review', $order) }}" class="vstack gap-3">
    @csrf

    @error('review')
        <x-notice color="danger" icon="x-circle" :heading="$message" />
    @enderror

    <fieldset aria-describedby="rating-error">
        <legend class="form-label fs-6">{{ __('Rating') }}</legend>
        @foreach (range(5, 1) as $value)
            <label for="rating-{{ $value }}" class="d-flex align-items-center gap-3 py-2 fs-5">
                <input
                    type="radio"
                    id="rating-{{ $value }}"
                    name="rating"
                    value="{{ $value }}"
                    @class(['form-check-input flex-shrink-0 mt-0', 'is-invalid' => $errors->has('rating')])
                    @checked(old('rating', $review?->rating) == $value)
                    required
                >
                <x-rating :rating="$value" />
            </label>
        @endforeach
        @error('rating')
            <p id="rating-error" class="invalid-feedback d-block">{{ $message }}</p>
        @enderror
    </fieldset>

    <x-textarea
        name="comment"
        :label="__('Comment (optional)')"
        :hint="__('Up to 500 characters. Everyone can read it, so leave out your address and phone number.')"
        rows="4"
        maxlength="500"
    >{{ old('comment', $review?->comment) }}</x-textarea>

    {{-- No period at the end, because the short name has its own. --}}
    <p class="text-body-secondary">{{ __('The store page shows your name as :name', ['name' => $order->shortCustomerName()]) }}</p>

    <button type="submit" class="btn {{ $review ? 'btn-light' : 'btn-primary btn-lg' }}">{{ $review ? __('Save changes') : __('Send review') }}</button>
</form>
