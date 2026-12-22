@props(['id', 'title', 'action', 'submit', 'method' => 'PATCH', 'cancel' => __('Cancel'), 'color' => 'primary', 'files' => false, 'open' => false])

{{-- Asks before something that is hard to undo. Open it with data-bs-toggle="modal" data-bs-target="#id". `files` allows uploads, and `open` shows it at once, for example after an error in its form. --}}
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-title" aria-hidden="true" @if ($open) data-open @endif>
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ $action }}" class="modal-content" @if ($files) enctype="multipart/form-data" @endif>
            @csrf
            @method($method)

            <div class="modal-body vstack gap-3">
                <h2 id="{{ $id }}-title" class="modal-title">{{ $title }}</h2>
                {{ $slot }}
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ $cancel }}</button>
                <button type="submit" class="btn btn-{{ $color }}">{{ $submit }}</button>
            </div>
        </form>
    </div>
</div>
