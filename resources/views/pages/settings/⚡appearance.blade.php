<?php

use Livewire\Component;
use Livewire\Attributes\Title;

new #[Title('Appearance settings')] class extends Component {
    //
}; ?>

<section>
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('Appearance')" :subheading="__('Update the appearance settings for your account')">
        <div class="btn-group align-self-start" role="group" aria-label="{{ __('Appearance') }}" x-data="{ choice: window.appearance.get() }" x-init="$watch('choice', (value) => window.appearance.set(value))">
            @foreach (['light' => ['sun', __('Light')], 'dark' => ['moon', __('Dark')], 'system' => ['display', __('System')]] as $value => [$icon, $name])
                <input type="radio" class="btn-check" id="appearance-{{ $value }}" value="{{ $value }}" x-model="choice">
                <label class="btn btn-light px-3" x-bind:class="choice === '{{ $value }}' && 'btn-dark'" for="appearance-{{ $value }}"><i class="bi bi-{{ $icon }} me-1" aria-hidden="true"></i> {{ $name }}</label>
            @endforeach
        </div>
    </x-pages::settings.layout>
</section>
