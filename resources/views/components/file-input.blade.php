@props(['name', 'label', 'hint', 'accept'])

{{-- Every upload is limited to 2 MB. Checked here too, because the server answers a much larger file with a bare error page. --}}
<x-field :id="$name" :$name :$label :$hint class="flex-grow-1">
    <div
        x-data="{
            fileName: '',
            fileType: '',
            preview: '',
            pick(file) {
                URL.revokeObjectURL(this.preview);
                this.fileName = file?.name ?? '';
                this.fileType = file?.type ?? '';
                this.preview = this.fileType.startsWith('image/') ? URL.createObjectURL(file) : '';
            },
            destroy() {
                URL.revokeObjectURL(this.preview);
            },
        }"
    >
        <input
            id="{{ $name }}"
            type="file"
            x-on:change="$el.setCustomValidity($el.files[0]?.size > 2 * 1024 * 1024 ? @js(__('The file is larger than 2 MB.')) : ''); $el.reportValidity(); pick($el.files[0])"
            name="{{ $name }}"
            accept="{{ $accept }}"
            aria-describedby="{{ $name }}-hint"
            {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }}
        >

        <div aria-live="polite">
            <div x-show="fileName" x-cloak>
                <div class="d-flex align-items-center gap-2 mt-2">
                    <template x-if="preview">
                        <img class="thumb" x-bind:src="preview" alt="{{ __('Preview of the chosen image') }}">
                    </template>
                    <template x-if="! preview">
                        <i class="bi fs-2" x-bind:class="fileType === 'application/pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark'" aria-hidden="true"></i>
                    </template>
                    <span class="text-break" x-text="fileName"></span>
                </div>
            </div>
        </div>
    </div>
</x-field>
