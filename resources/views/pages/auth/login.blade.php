<x-layouts::auth :title="__('Log in')">
    <div class="vstack gap-4">
        <x-auth-header :title="__('Log in to your account')" :description="__('Enter your email and password below to log in')" />
        <x-auth-session-status class="text-center" :status="session('status')" />

        <x-passkey-verify />

        <form method="POST" action="{{ route('login.store') }}" class="vstack gap-4">
            @csrf
            <x-input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autofocus
                autocomplete="email"
                placeholder="email@example.com"
            />
            <x-input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="current-password"
                :placeholder="__('Password')"
           
            />

            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}" class="link-tap mt-n3">{{ __('Forgot your password?') }}</a>
            @endif
            <div class="form-check">
                <input type="checkbox" class="form-check-input" id="remember" name="remember" value="on" @checked(old('remember'))>
                <label class="form-check-label" for="remember">{{ __('Remember me') }}</label>
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-100" data-test="login-button">
                {{ __('Log in') }}
            </button>
        </form>

        <div class="text-center">
            <span>{{ __('Don\'t have an account?') }}</span>
            <a href="{{ route('register') }}" class="link-tap">{{ __('Sign up') }}</a>
        </div>
    </div>
</x-layouts::auth>
