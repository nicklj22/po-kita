<x-layouts::app :title="__('Login history')">
    <div class="w-full max-w-3xl space-y-8">
        <div>
            <flux:heading size="xl" level="1">{{ __('Login history') }}</flux:heading>
            <flux:subheading size="lg">{{ __('Each sign-up and login, with the IP address and browser it came from. Select a name to see only that account, or an IP address to see every account that used it.') }}</flux:subheading>
        </div>

        @if ($user || $ip !== '')
            <div class="flex flex-wrap items-center gap-x-4">
                @if ($user)
                    <flux:text>{{ __('Showing :name (:email) only', ['name' => $user->name, 'email' => $user->email]) }}</flux:text>
                @endif
                @if ($ip !== '')
                    <flux:text>{{ __('Showing IP address :ip only', ['ip' => $ip]) }}</flux:text>
                @endif
                <flux:link :href="route('admin.logins.index')" class="inline-flex min-h-11 items-center text-sm font-medium" wire:navigate>{{ __('Show everyone') }}</flux:link>
            </div>
        @endif

        @if ($records->isEmpty())
            @if ($user || $ip !== '')
                <flux:callout icon="arrow-right-end-on-rectangle" :heading="$user ? __('No logins recorded for this account') : __('No logins recorded for this IP address')" :text="__('Sign-ups and logins from before the login history was added are not recorded.')" />
            @else
                <flux:callout icon="arrow-right-end-on-rectangle" :heading="__('No logins recorded yet')" :text="__('Each sign-up and login shows up here as it happens.')" />
            @endif
        @else
            <ul class="card divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($records as $record)
                    <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 p-4">
                        <div class="min-w-0 flex-1 basis-64">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($record->user)
                                    <flux:link :href="route('admin.logins.index', ['user' => $record->user])" class="inline-flex min-h-11 items-center font-medium" wire:navigate>{{ $record->user->name }}</flux:link>
                                @else
                                    <flux:text variant="strong" class="font-medium">{{ __('Deleted account') }}</flux:text>
                                @endif
                                @if ($record->user?->isAdmin())
                                    <flux:badge size="sm">{{ __('Admin') }}</flux:badge>
                                @endif
                            </div>
                            <flux:text class="break-words">{{ $record->user->email ?? $record->email }}</flux:text>
                            <flux:text>
                                {{ $record->type->label() }}
                                · <span title="{{ $record->user_agent }}">{{ $record->device() }}</span>
                            </flux:text>
                            @if ($record->ip_address)
                                <flux:link :href="route('admin.logins.index', ['ip' => $record->ip_address])" class="inline-flex min-h-11 items-center text-sm font-medium break-all" wire:navigate>{{ __('IP :ip', ['ip' => $record->ip_address]) }}</flux:link>
                            @else
                                <flux:text>{{ __('No IP address recorded') }}</flux:text>
                            @endif
                        </div>

                        <flux:text class="shrink-0">{{ datetime_wib($record->created_at) }}</flux:text>
                    </li>
                @endforeach
            </ul>

            <x-pager :paginator="$records" />
        @endif
    </div>
</x-layouts::app>
