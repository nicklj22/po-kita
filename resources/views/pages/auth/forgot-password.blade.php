<x-layouts::auth :title="__('Forgot password')">
    <div class="vstack gap-4">
        <x-auth-header :title="__('Forgot password')" :description="__('Enter your email to receive a password reset link')" />
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.email') }}" class="vstack gap-4">
            @csrf
            <x-input
                name="email"
                :label="__('Email address')"
                type="email"
                required
                autofocus
                placeholder="email@example.com"
            />

            <button type="submit" class="btn btn-primary btn-lg w-100" data-test="email-password-reset-link-button">
                {{ __('Email password reset link') }}
            </button>
        </form>

        <div class="text-center">
            <span>{{ __('Or, return to') }}</span>
            <a href="{{ route('login') }}" class="link-tap">{{ __('log in') }}</a>
        </div>
    </div>
</x-layouts::auth>
