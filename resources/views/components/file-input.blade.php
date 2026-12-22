@props(['name', 'label', 'hint', 'accept'])

{{-- Every upload is limited to 2 MB. Checked here too, because the server answers a much larger file with a bare error page. --}}
<x-field :id="$name" :$name :$label :$hint class="flex-grow-1">
    <input
        id="{{ $name }}"
        type="file"
        x-data
        x-on:change="$el.setCustomValidity($el.files[0]?.size > 2 * 1024 * 1024 ? @js(__('The file is larger than 2 MB.')) : ''); $el.reportValidity()"
        name="{{ $name }}"
        accept="{{ $accept }}"
        aria-describedby="{{ $name }}-hint"
        {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }}
    >
</x-field>
