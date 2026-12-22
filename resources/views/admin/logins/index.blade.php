<x-layouts::app :title="__('Login history')">
    <div class="col-xl-10 vstack gap-5">
        <div>
            <h1>{{ __('Login history') }}</h1>
            <p class="text-body-secondary">{{ __('Each sign-up and login, with the IP address and browser it came from. Select a name to see only that account, or an IP address to see every account that used it.') }}</p>
        </div>

        @if ($user || $ip !== '')
            <div class="d-flex flex-wrap align-items-center gap-3">
                @if ($user)
                    <p class="text-body-secondary">{{ __('Showing :name (:email) only', ['name' => $user->name, 'email' => $user->email]) }}</p>
                @endif
                @if ($ip !== '')
                    <p class="text-body-secondary">{{ __('Showing IP address :ip only', ['ip' => $ip]) }}</p>
                @endif
                <a href="{{ route('admin.logins.index') }}" class="link-tap small">{{ __('Show everyone') }}</a>
            </div>
        @endif

        @if ($records->isEmpty())
            @if ($user || $ip !== '')
                <x-notice icon="box-arrow-in-right" :heading="$user ? __('No logins recorded for this account') : __('No logins recorded for this IP address')" :text="__('Sign-ups and logins from before the login history was added are not recorded.')" />
            @else
                <x-notice icon="box-arrow-in-right" :heading="__('No logins recorded yet')" :text="__('Each sign-up and login shows up here as it happens.')" />
            @endif
        @else
            <ul class="list-group list-group-flush">
                @foreach ($records as $record)
                    <li class="d-flex flex-wrap align-items-start justify-content-between gap-3 list-group-item">
                        <div class="col-12 col-md">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                @if ($record->user)
                                    <a href="{{ route('admin.logins.index', ['user' => $record->user]) }}" class="link-tap">{{ $record->user->name }}</a>
                                @else
                                    <p class="fw-bold">{{ __('Deleted account') }}</p>
                                @endif
                                @if ($record->user?->isAdmin())
                                    <x-status>{{ __('Admin') }}</x-status>
                                @endif
                            </div>
                            <p class="text-body-secondary text-break">{{ $record->user->email ?? $record->email }}</p>
                            <p class="text-body-secondary">
                                {{ $record->type->label() }}
                                · <span title="{{ $record->user_agent }}">{{ $record->device() }}</span>
                            </p>
                            @if ($record->ip_address)
                                <a href="{{ route('admin.logins.index', ['ip' => $record->ip_address]) }}" class="link-tap small text-break">{{ __('IP :ip', ['ip' => $record->ip_address]) }}</a>
                            @else
                                <p class="text-body-secondary">{{ __('No IP address recorded') }}</p>
                            @endif
                        </div>

                        <p class="text-body-secondary flex-shrink-0">{{ datetime_wib($record->created_at) }}</p>
                    </li>
                @endforeach
            </ul>

            <x-pager :paginator="$records" />
        @endif
    </div>
</x-layouts::app>
