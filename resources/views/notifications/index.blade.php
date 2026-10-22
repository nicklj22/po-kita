<x-layouts::app :title="__('Notifications')">
    <div class="w-full max-w-3xl space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">{{ __('Notifications') }}</flux:heading>
                <flux:subheading>
                    {{ $unreadCount > 0 ? trans_choice('{1} 1 unread|[2,*] :count unread', $unreadCount) : __('Nothing unread') }}
                </flux:subheading>
            </div>

            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read') }}">
                    @csrf
                    <flux:button type="submit" class="h-11!">{{ __('Mark all as read') }}</flux:button>
                </form>
            @endif
        </div>

        @if (session('status'))
            <flux:callout icon="check-circle" :heading="session('status')" />
        @endif

        @if ($notifications->isEmpty())
            <flux:callout icon="bell" :heading="__('No notifications yet')" :text="__('New orders, transfer proofs to check, and batches that close on their own show up here.')" />
        @else
            <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($notifications as $notification)
                    <li class="px-4 py-2">
                        <div class="flex flex-wrap items-center gap-x-2">
                            <flux:link :href="route('notifications.show', $notification->id)" class="inline-flex min-h-11 items-center font-medium">{{ $notification->data['title'] }}</flux:link>
                            @if ($notification->read_at === null)
                                <flux:badge size="sm">{{ __('New') }}</flux:badge>
                            @endif
                        </div>
                        <flux:text>{{ $notification->data['body'] }}</flux:text>
                        <flux:text class="mt-1 mb-2 tabular-nums">{{ datetime_wib($notification->created_at) }}</flux:text>
                    </li>
                @endforeach
            </ul>

            <x-pager :paginator="$notifications" />
        @endif
    </div>
</x-layouts::app>
