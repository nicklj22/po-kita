@props(['events', 'actors' => false])

{{-- Newest first, because the last thing that happened is what people open the page for. --}}
<ol {{ $attributes->class('divide-y divide-zinc-200 dark:divide-zinc-700') }}>
    @foreach ($events as $event)
        <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 py-3">
            <flux:text variant="strong" class="min-w-0 break-words">{{ $event->text() }}</flux:text>
            <flux:text class="tabular-nums">
                {{ datetime_wib($event->created_at) }}
                @if ($actors)
                    · {{ match (true) {
                        $event->type->isByBuyer() => __('buyer'),
                        $event->user_id !== null => $event->user->name,
                        default => __('automatic'),
                    } }}
                @endif
            </flux:text>
        </li>
    @endforeach
</ol>
