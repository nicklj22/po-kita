@use('Illuminate\Support\Facades\Gate')

<x-layouts::app :title="__('Payment accounts')">
    <div class="w-full max-w-2xl">
        <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div>
                <flux:heading size="xl" level="1">{{ __('Payment accounts') }}</flux:heading>
                <flux:subheading size="lg">{{ __('Buyers who pay by transfer see these accounts.') }}</flux:subheading>
            </div>

            <flux:button variant="primary" icon="plus" class="h-11!" :href="route('payment-methods.create')" wire:navigate>
                {{ __('Add account') }}
            </flux:button>
        </div>

        @if (session('status'))
            <flux:callout icon="check-circle" :heading="session('status')" class="mb-6" />
        @endif

        @if ($paymentMethods->isEmpty())
            <flux:callout icon="banknotes" :heading="__('No payment accounts yet')" :text="__('Add a bank account, an e-wallet, or a QRIS code so buyers know where to send their money.')" />
        @else
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($paymentMethods as $paymentMethod)
                    @php($deletion = Gate::inspect('delete', $paymentMethod))
                    <div class="flex flex-wrap items-center gap-4 p-4">
                        @if ($paymentMethod->qrisImageUrl())
                            <img src="{{ $paymentMethod->qrisImageUrl() }}" alt="{{ __('QRIS code') }}" class="size-14 shrink-0 rounded-md border border-zinc-200 object-cover dark:border-zinc-700">
                        @endif

                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <flux:heading>{{ $paymentMethod->provider }}</flux:heading>
                                <flux:badge size="sm">{{ $paymentMethod->type->label() }}</flux:badge>
                            </div>
                            <flux:text class="truncate">
                                {{ $paymentMethod->account_name }}{{ $paymentMethod->account_number ? ' · '.$paymentMethod->account_number : '' }}
                            </flux:text>
                        </div>

                        <div class="flex gap-2">
                            <flux:button icon="pencil-square" class="h-11!" :href="route('payment-methods.edit', $paymentMethod)" wire:navigate>
                                {{ __('Edit') }}
                            </flux:button>

                            @if ($deletion->allowed())
                                <flux:modal.trigger :name="'delete-payment-method-'.$paymentMethod->id">
                                    <flux:button variant="ghost" icon="trash" class="h-11!">{{ __('Delete') }}</flux:button>
                                </flux:modal.trigger>
                            @endif
                        </div>

                        @if ($deletion->denied())
                            <flux:text class="basis-full">{{ $deletion->message() }}</flux:text>
                        @else
                            <flux:modal :name="'delete-payment-method-'.$paymentMethod->id" class="max-w-md">
                                <form method="POST" action="{{ route('payment-methods.destroy', $paymentMethod) }}" class="space-y-6">
                                    @csrf
                                    @method('DELETE')

                                    <div>
                                        <flux:heading size="lg">{{ __('Delete :provider?', ['provider' => $paymentMethod->provider]) }}</flux:heading>
                                        <flux:subheading>{{ __('Buyers will no longer see this account.') }}</flux:subheading>
                                    </div>

                                    <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                                        <flux:modal.close>
                                            <flux:button variant="filled" class="h-11!">{{ __('Cancel') }}</flux:button>
                                        </flux:modal.close>

                                        <flux:button variant="danger" type="submit" class="h-11!">{{ __('Delete') }}</flux:button>
                                    </div>
                                </form>
                            </flux:modal>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts::app>
