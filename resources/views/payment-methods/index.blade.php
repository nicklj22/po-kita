@use('Illuminate\Support\Facades\Gate')

<x-layouts::app :title="__('Payment accounts')">
    <div class="col-xl-9">
        <div class="mb-4 d-flex flex-wrap align-items-start justify-content-between gap-3">
            <div>
                <h1>{{ __('Payment accounts') }}</h1>
                <p class="text-body-secondary">{{ __('Buyers who pay by transfer see these accounts.') }}</p>
            </div>

            <a href="{{ route('payment-methods.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                {{ __('Add account') }}
            </a>
        </div>

        @if (session('status'))
            <x-notice icon="check-circle" :heading="session('status')" class="mb-4" />
        @endif

        @if ($paymentMethods->isEmpty())
            <x-notice icon="cash-stack" :heading="__('No payment accounts yet')" :text="__('Add a bank account, an e-wallet, or a QRIS code so buyers know where to send their money.')" />
        @else
            <div class="list-group list-group-flush">
                @foreach ($paymentMethods as $paymentMethod)
                    @php($deletion = Gate::inspect('delete', $paymentMethod))
                    <div class="d-flex flex-wrap align-items-center gap-3 list-group-item">
                        @if ($paymentMethod->qrisImageUrl())
                            <img src="{{ $paymentMethod->qrisImageUrl() }}" alt="{{ __('QRIS code') }}" class="thumb">
                        @endif

                        <div class="col">
                            <div class="d-flex align-items-center gap-2">
                                <p class="fw-bold">{{ $paymentMethod->provider }}</p>
                                <x-status>{{ $paymentMethod->type->label() }}</x-status>
                            </div>
                            <p class="text-body-secondary text-truncate">
                                {{ $paymentMethod->account_name }}{{ $paymentMethod->account_number ? ' · '.$paymentMethod->account_number : '' }}
                            </p>
                        </div>

                        <div class="d-flex gap-2">
                            <a href="{{ route('payment-methods.edit', $paymentMethod) }}" class="btn btn-light"><i class="bi bi-pencil me-1" aria-hidden="true"></i>
                                {{ __('Edit') }}
                            </a>

                            @if ($deletion->allowed())
                                <button type="button" class="btn btn-link" data-bs-toggle="modal" data-bs-target="#delete-payment-method-{{ $paymentMethod->id }}"><i class="bi bi-trash me-1" aria-hidden="true"></i> {{ __('Delete') }}</button>
                            @endif
                        </div>

                        @if ($deletion->denied())
                            <p class="text-body-secondary w-100">{{ $deletion->message() }}</p>
                        @else
                            <x-modal
                                id="delete-payment-method-{{ $paymentMethod->id }}"
                                :title="__('Delete :provider?', ['provider' => $paymentMethod->provider])"
                                :action="route('payment-methods.destroy', $paymentMethod)"
                                method="DELETE"
                                :submit="__('Delete')"
                                color="danger"
                            >
                                <p>{{ __('Buyers will no longer see this account.') }}</p>
                            </x-modal>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts::app>
