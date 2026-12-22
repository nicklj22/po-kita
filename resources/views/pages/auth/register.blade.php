<x-layouts::auth :title="__('Register')">
    <div class="vstack gap-4">
        <x-auth-header :title="__('Create an account')" :description="__('Enter your details below to create your account')" />
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('register.store') }}" class="vstack gap-4">
            @csrf
            <x-input
                name="name"
                :label="__('Name')"
                :value="old('name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')"
            />
            <x-input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autocomplete="email"
                placeholder="email@example.com"
            />
            <x-input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
            />
            <x-input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
            />

            <button type="submit" class="btn btn-primary btn-lg w-100" data-test="register-user-button">
                {{ __('Create account') }}
            </button>
        </form>

        <div class="text-center">
            <span>{{ __('Already have an account?') }}</span>
            <a href="{{ route('login') }}" class="link-tap">{{ __('Log in') }}</a>
        </div>
    </div>
</x-layouts::auth>
