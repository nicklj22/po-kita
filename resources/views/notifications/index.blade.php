<x-layouts::app :title="__('Notifications')">
    <div class="col-xl-10 vstack gap-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <h1>{{ __('Notifications') }}</h1>
                <p class="text-body-secondary">
                    {{ $unreadCount > 0 ? trans_choice('{1} 1 unread|[2,*] :count unread', $unreadCount) : __('Nothing unread') }}
                </p>
            </div>

            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read') }}">
                    @csrf
                    <button type="submit" class="btn btn-light">{{ __('Mark all as read') }}</button>
                </form>
            @endif
        </div>

        @if (session('status'))
            <x-notice icon="check-circle" :heading="session('status')" />
        @endif

        @if ($notifications->isEmpty())
            <x-notice icon="bell" :heading="__('No notifications yet')" :text="__('New orders, transfer proofs to check, reviews, and batches that close on their own show up here.')" />
        @else
            <ul class="list-group list-group-flush">
                @foreach ($notifications as $notification)
                    <li class="list-group-item">
                        <div class="d-flex flex-wrap align-items-center column-gap-2">
                            <a href="{{ route('notifications.show', $notification->id) }}" class="link-tap">{{ $notification->data['title'] }}</a>
                            @if ($notification->read_at === null)
                                <x-status>{{ __('New') }}</x-status>
                            @endif
                        </div>
                        <p class="text-body-secondary">{{ $notification->data['body'] }}</p>
                        <p class="text-body-secondary mt-1 mb-2 font-monospace">{{ datetime_wib($notification->created_at) }}</p>
                    </li>
                @endforeach
            </ul>

            <x-pager :paginator="$notifications" />
        @endif
    </div>
</x-layouts::app>
