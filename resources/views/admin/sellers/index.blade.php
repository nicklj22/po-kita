<x-layouts::app :title="__('Sellers')">
    <div class="col-xl-10 vstack gap-5">
        <div>
            <h1>{{ __('Sellers') }}</h1>
            <p class="text-body-secondary">{{ __('Verify stores you have checked. Suspending a seller logs them out and stops their orders and payments.') }}</p>
        </div>

        @if (session('status'))
            <x-notice icon="check-circle" :heading="session('status')" />
        @endif

        <form method="GET" action="{{ route('admin.sellers.index') }}" role="search" class="d-flex flex-wrap align-items-end gap-3">
            <x-input type="search" name="search" :label="__('Search')" :value="$search" :placeholder="__('Name, email, or store')" wrapper="col-12 col-md" />
            <button type="submit" class="btn btn-light">{{ __('Search') }}</button>
        </form>

        @if ($sellers->isEmpty())
            @if ($search !== '')
                <x-notice icon="search" :heading="__('No sellers match “:search”', ['search' => $search])" :text="__('Try part of their name, email, or store name.')" />
            @else
                <x-notice icon="people" :heading="__('No sellers yet')" :text="__('Sellers show up here once they register.')" />
            @endif
        @else
            <ul class="list-group list-group-flush">
                @foreach ($sellers as $seller)
                    <li class="d-flex flex-wrap align-items-center gap-3 list-group-item">
                        <div class="col-12 col-md">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <p class="fw-bold">{{ $seller->name }}</p>
                                @if ($seller->suspended_at)
                                    <x-status color="danger">{{ __('Suspended') }}</x-status>
                                @endif
                                @if ($seller->store?->verified_at)
                                    <x-status color="success"><i class="bi bi-patch-check-fill" aria-hidden="true"></i> {{ __('Verified') }}</x-status>
                                @endif
                            </div>
                            <p class="text-body-secondary text-break">{{ $seller->email }}</p>
                            @if ($seller->store)
                                <a href="{{ route('stores.public', $seller->store) }}" class="link-tap small">{{ $seller->store->name }}</a>
                            @endif
                            <p class="text-body-secondary">
                                {{ $seller->store
                                    ? trans_choice('{0} No batches|{1} 1 batch|[2,*] :count batches', $seller->store->batches_count)
                                    : __('No store set up yet') }}
                                · {{ __('Joined :date', ['date' => $seller->created_at->translatedFormat('j M Y')]) }}
                            </p>
                            @if ($seller->suspended_at)
                                <p class="text-body-secondary">{{ __('Suspended :date', ['date' => datetime_wib($seller->suspended_at)]) }}</p>
                            @endif
                            <a href="{{ route('admin.logins.index', ['user' => $seller]) }}" class="link-tap small">{{ __('Login history') }}</a>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            @if ($seller->store)
                                <form method="POST" action="{{ $seller->store->verified_at ? route('admin.sellers.unverify', $seller) : route('admin.sellers.verify', $seller) }}">
                                    @csrf
                                    @method($seller->store->verified_at ? 'DELETE' : 'PUT')
                                    <button type="submit" class="btn btn-light">{{ $seller->store->verified_at ? __('Remove verification') : __('Verify store') }}</button>
                                </form>
                            @endif

                            @if ($seller->suspended_at)
                                <form method="POST" action="{{ route('admin.sellers.unsuspend', $seller) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-light">{{ __('Unsuspend') }}</button>
                                </form>
                            @else
                                <button type="button" class="btn btn-link" data-bs-toggle="modal" data-bs-target="#suspend-seller-{{ $seller->id }}">{{ __('Suspend') }}</button>
                            @endif
                        </div>

                        @unless ($seller->suspended_at)
                            <x-modal
                                id="suspend-seller-{{ $seller->id }}"
                                :title="__('Suspend :name?', ['name' => $seller->name])"
                                :action="route('admin.sellers.suspend', $seller)"
                                method="PUT"
                                :submit="__('Suspend seller')"
                                color="danger"
                            >
                                <p>{{ __('They are logged out. Until you unsuspend them, their batches take no orders, and buyers cannot pay for orders already placed or get payment reminders.') }}</p>
                            </x-modal>
                        @endunless
                    </li>
                @endforeach
            </ul>

            <x-pager :paginator="$sellers" />
        @endif
    </div>
</x-layouts::app>
