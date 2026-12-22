@props(['name', 'label', 'hint' => null, 'id' => $name])

<x-field :$id :$name :$label :$hint>
    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }}
        @if ($errors->has($name)) aria-invalid="true" @endif
        aria-describedby="{{ $id }}-hint {{ $id }}-error"
    >{{ $slot }}</textarea>
</x-field>
