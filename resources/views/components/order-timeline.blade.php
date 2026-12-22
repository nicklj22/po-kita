@props(['events', 'actors' => false])

{{-- Newest first, because the last thing that happened is what people open the page for. --}}
<ol {{ $attributes->class('list-group list-group-flush') }}>
    @foreach ($events as $event)
        <li class="list-group-item d-flex flex-wrap align-items-baseline justify-content-between column-gap-3">
            <span class="text-break">{{ $event->text() }}</span>
            <span class="small font-monospace text-body-secondary">
                {{ datetime_wib($event->created_at) }}
                @if ($actors)
                    · {{ match (true) {
                        $event->type->isByBuyer() => __('buyer'),
                        $event->user_id !== null => $event->user->name,
                        default => __('automatic'),
                    } }}
                @endif
            </span>
        </li>
    @endforeach
</ol>
