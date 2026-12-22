<form method="POST" action="{{ route('locale.update') }}" {{ $attributes }}>
    @csrf
    <div class="btn-group" role="group" aria-label="{{ __('Language') }}">
        @foreach (config('app.locales') as $code => $name)
            <button
                name="locale"
                value="{{ $code }}"
                lang="{{ $code }}"
                aria-label="{{ $name }}"
                aria-pressed="{{ app()->getLocale() === $code ? 'true' : 'false' }}"
                @class(['btn px-3 text-uppercase', 'btn-dark' => app()->getLocale() === $code, 'btn-light' => app()->getLocale() !== $code])
            >{{ $code }}</button>
        @endforeach
    </div>
</form>
