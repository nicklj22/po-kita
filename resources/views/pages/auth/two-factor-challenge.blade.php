<x-layouts::auth :title="__('Two-factor authentication')">
    <form
        method="POST"
        action="{{ route('two-factor.login.store') }}"
        class="vstack gap-4"
        x-cloak
        x-data="{
            recovery: @js($errors->has('recovery_code')),
            init() {
                this.$nextTick(() => this.focus());
            },
            toggle() {
                this.recovery = ! this.recovery;
                this.$refs.code.value = '';
                this.$refs.recovery_code.value = '';
                this.$nextTick(() => this.focus());
            },
            focus() {
                (this.recovery ? this.$refs.recovery_code : this.$refs.code).focus();
            },
        }"
    >
        @csrf

        <div x-show="! recovery" class="vstack gap-4">
            <x-auth-header :title="__('Authentication code')" :description="__('Enter the authentication code provided by your authenticator application.')" />
            <x-input
                name="code"
                :label="__('Code')"
                x-ref="code"
                x-bind:disabled="recovery"
                x-bind:required="! recovery"
                class="form-control-code"
                inputmode="numeric"
                maxlength="6"
                autocomplete="one-time-code"
           
            />
        </div>

        <div x-show="recovery" class="vstack gap-4">
            <x-auth-header :title="__('Recovery code')" :description="__('Please confirm access to your account by entering one of your emergency recovery codes.')" />
            <x-input
                name="recovery_code"
                :label="__('Recovery code')"
                x-ref="recovery_code"
                x-bind:disabled="! recovery"
                x-bind:required="recovery"
                class="font-monospace"
                autocomplete="one-time-code"
           
            />
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-100">{{ __('Continue') }}</button>

        <button type="button" class="btn btn-link align-self-center" x-on:click="toggle()">
            <span x-show="! recovery">{{ __('login using a recovery code') }}</span>
            <span x-show="recovery">{{ __('login using an authentication code') }}</span>
        </button>
    </form>
</x-layouts::auth>
