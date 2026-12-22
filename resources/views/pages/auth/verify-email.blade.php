<x-layouts::auth :title="__('Email verification')">
    <x-auth-header
        :title="__('Email verification')"
        :description="__('Please verify your email address by clicking on the link we just emailed to you.')"
    />

    @if (session('status') == 'verification-link-sent')
        <x-notice icon="check-circle" :heading="__('A new verification link has been sent to the email address you provided during registration.')" />
    @endif

    <p>{{ __('Not in your inbox after a few minutes? Check your spam or junk folder. If it is not there either, resend it below.') }}</p>

    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <button type="submit" class="btn btn-primary btn-lg w-100">{{ __('Resend verification email') }}</button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="text-center">
        @csrf
        <button type="submit" class="btn btn-link" data-test="logout-button">{{ __('Log out') }}</button>
    </form>
</x-layouts::auth>
