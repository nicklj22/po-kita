<x-layouts::app :title="__('Sellers')">
    <div class="w-full max-w-3xl space-y-8">
        <div>
            <flux:heading size="xl" level="1">{{ __('Sellers') }}</flux:heading>
            <flux:subheading size="lg">{{ __('Verify stores you have checked. Suspending a seller logs them out and stops their orders and payments.') }}</flux:subheading>
        </div>

        @if (session('status'))
            <flux:callout icon="check-circle" :heading="session('status')" />
        @endif

        <form method="GET" action="{{ route('admin.sellers.index') }}" role="search" class="flex flex-wrap items-end gap-3">
            <flux:input type="search" name="search" :label="__('Search')" :value="$search" :placeholder="__('Name, email, or store')" class="min-w-0 flex-1 basis-56" />
            <flux:button type="submit" class="h-11!">{{ __('Search') }}</flux:button>
        </form>

        @if ($sellers->isEmpty())
            @if ($search !== '')
                <flux:callout icon="magnifying-glass" :heading="__('No sellers match “:search”', ['search' => $search])" :text="__('Try part of their name, email, or store name.')" />
            @else
                <flux:callout icon="users" :heading="__('No sellers yet')" :text="__('Sellers show up here once they register.')" />
            @endif
        @else
            <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($sellers as $seller)
                    <li class="flex flex-wrap items-center gap-4 p-4">
                        <div class="min-w-0 flex-1 basis-64">
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:heading>{{ $seller->name }}</flux:heading>
                                @if ($seller->suspended_at)
                                    <flux:badge size="sm" color="red">{{ __('Suspended') }}</flux:badge>
                                @endif
                                @if ($seller->store?->verified_at)
                                    <flux:badge size="sm" color="green" icon="check-badge">{{ __('Verified') }}</flux:badge>
                                @endif
                            </div>
                            <flux:text class="break-words">{{ $seller->email }}</flux:text>
                            @if ($seller->store)
                                <flux:link :href="route('stores.public', $seller->store)" class="inline-flex min-h-11 items-center text-sm font-medium">{{ $seller->store->name }}</flux:link>
                            @endif
                            <flux:text>
                                {{ $seller->store
                                    ? trans_choice('{0} No batches|{1} 1 batch|[2,*] :count batches', $seller->store->batches_count)
                                    : __('No store set up yet') }}
                                · {{ __('Joined :date', ['date' => $seller->created_at->translatedFormat('j M Y')]) }}
                            </flux:text>
                            @if ($seller->suspended_at)
                                <flux:text>{{ __('Suspended :date', ['date' => datetime_wib($seller->suspended_at)]) }}</flux:text>
                            @endif
                            <flux:link :href="route('admin.logins.index', ['user' => $seller])" class="inline-flex min-h-11 items-center text-sm font-medium" wire:navigate>{{ __('Login history') }}</flux:link>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            @if ($seller->store)
                                <form method="POST" action="{{ $seller->store->verified_at ? route('admin.sellers.unverify', $seller) : route('admin.sellers.verify', $seller) }}">
                                    @csrf
                                    @method($seller->store->verified_at ? 'DELETE' : 'PUT')
                                    <flux:button type="submit" class="h-11!">{{ $seller->store->verified_at ? __('Remove verification') : __('Verify store') }}</flux:button>
                                </form>
                            @endif

                            @if ($seller->suspended_at)
                                <form method="POST" action="{{ route('admin.sellers.unsuspend', $seller) }}">
                                    @csrf
                                    @method('DELETE')
                                    <flux:button type="submit" class="h-11!">{{ __('Unsuspend') }}</flux:button>
                                </form>
                            @else
                                <flux:modal.trigger :name="'suspend-seller-'.$seller->id">
                                    <flux:button variant="ghost" class="h-11!">{{ __('Suspend') }}</flux:button>
                                </flux:modal.trigger>
                            @endif
                        </div>

                        @unless ($seller->suspended_at)
                            <flux:modal :name="'suspend-seller-'.$seller->id" class="max-w-md">
                                <form method="POST" action="{{ route('admin.sellers.suspend', $seller) }}" class="space-y-6">
                                    @csrf
                                    @method('PUT')

                                    <div>
                                        <flux:heading size="lg">{{ __('Suspend :name?', ['name' => $seller->name]) }}</flux:heading>
                                        <flux:subheading>{{ __('They are logged out. Until you unsuspend them, their batches take no orders, and buyers cannot pay for orders already placed or get payment reminders.') }}</flux:subheading>
                                    </div>

                                    <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                                        <flux:modal.close>
                                            <flux:button variant="filled" class="h-11!">{{ __('Cancel') }}</flux:button>
                                        </flux:modal.close>

                                        {{-- Flux's danger red-500 is 3.8:1 behind white text; red-600 and red-700 pass. --}}
                                        <flux:button variant="danger" type="submit" class="h-11!">{{ __('Suspend seller') }}</flux:button>
                                    </div>
                                </form>
                            </flux:modal>
                        @endunless
                    </li>
                @endforeach
            </ul>

            <x-pager :paginator="$sellers" />
        @endif
    </div>
</x-layouts::app>
