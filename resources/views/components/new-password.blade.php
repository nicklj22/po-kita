@props(['name' => 'password'])

{{-- A field for a new password. The list below it shows every rule of Password::defaults() at once and ticks each one
     while typing. The form is not sent while a rule is unmet, so nothing typed gets lost. The server still checks. --}}
@php
    $applied = \Illuminate\Validation\Rules\Password::defaults()->appliedRules();

    $rules = array_filter([
        '.{'.$applied['min'].'}' => __('At least :count characters', ['count' => $applied['min']]),
        '\p{Lu}' => $applied['mixedCase'] ? __('One uppercase letter') : null,
        '\p{Ll}' => $applied['mixedCase'] ? __('One lowercase letter') : null,
        '\p{L}' => $applied['letters'] && ! $applied['mixedCase'] ? __('One letter') : null,
        '\p{N}' => $applied['numbers'] ? __('One number') : null,
        '[\p{Z}\p{S}\p{P}]' => $applied['symbols'] ? __('One symbol (like ! or ?)') : null,
    ]);
@endphp

<div
    x-data="{
        value: '',
        rules: @js(collect($rules)->map(fn ($text, $pattern) => compact('pattern', 'text'))->values()),
        met(rule) { return new RegExp(rule.pattern, 'su').test(this.value) },
        get missing() { return this.rules.filter((rule) => ! this.met(rule)).map((rule) => rule.text[0].toLowerCase() + rule.text.slice(1)).join(', ') },
        get message() { return this.value && this.missing ? @js(__('Your password still needs: :rules')).replace(':rules', this.missing) : '' },
    }"
    x-init="value = $el.querySelector('input').value{{ $attributes->has('wire:model') ? '; $wire.$watch(\''.$attributes->get('wire:model').'\', (typed) => value = typed)' : '' }}"
    x-effect="$el.querySelector('input').setCustomValidity(message)"
    x-on:input="value = $event.target.value"
>
    <x-input
        :name="$attributes->has('wire:model') ? null : $name"
        type="password"
        required
        autocomplete="new-password"
        aria-describedby="{{ $name }}-rules"
        passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
        {{ $attributes }}
    />

    <ul id="{{ $name }}-rules" class="list-unstyled vstack gap-1 mt-2 mb-0">
        @foreach (array_values($rules) as $index => $text)
            <li class="d-flex gap-2">
                <i class="bi bi-circle" x-bind:class="{ 'bi-circle': ! met(rules[{{ $index }}]), 'bi-check-circle-fill': met(rules[{{ $index }}]) }" aria-hidden="true"></i>
                <span>{{ $text }}<span class="visually-hidden" x-text="met(rules[{{ $index }}]) ? @js(', '.__('done')) : @js(', '.__('still missing'))"></span></span>
            </li>
        @endforeach
    </ul>
    @if ($applied['uncompromised'])
        <p class="form-text mb-0">{{ __('A password that appeared in a data leak is refused, even when every rule is met.') }}</p>
    @endif
    <span class="visually-hidden" role="status" x-text="message"></span>
</div>
