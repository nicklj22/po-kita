@props(['name', 'label', 'id' => $name, 'wrapper' => ''])

<x-field :$id :$name :$label class="{{ $wrapper }}">
    <select id="{{ $id }}" name="{{ $name }}" {{ $attributes->class(['form-select', 'is-invalid' => $errors->has($name)]) }}>
        {{ $slot }}
    </select>
</x-field>
