<?php

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\Product;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    private const MAX_PER_ITEM = 99;

    public Batch $batch;

    /**
     * Quantity per "product-variant" key, with variant 0 for a product without variants.
     *
     * @var array<string, int>
     */
    public array $quantities = [];

    /**
     * The cart lives in the session, so the checkout page and a reload see the same items.
     */
    public function mount(): void
    {
        foreach (session("carts.{$this->batch->id}", []) as $item) {
            $this->quantities[$item['product_id'].'-'.($item['variant_id'] ?? 0)] = $item['qty'];
        }
    }

    /**
     * Loaded on every request, so the remaining quota stays current.
     *
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        return $this->batch->products()->with(['variants' => fn ($variants) => $variants->orderBy('id')])->withHeldQuantity()->orderBy('id')->get();
    }

    /**
     * @return Collection<int, array{product: Product, variant: \App\Models\ProductVariant|null, name: string, unit_price: int, qty: int}>
     */
    #[Computed]
    public function lines(): Collection
    {
        $items = collect($this->quantities)->map(function (int $qty, string $key) {
            [$productId, $variantId] = array_map('intval', explode('-', $key));

            return ['product_id' => $productId, 'variant_id' => $variantId ?: null, 'qty' => $qty];
        });

        return $this->batch->setRelation('products', $this->products)->priceItems($items->values()->all());
    }

    #[Computed]
    public function accepting(): bool
    {
        return $this->batch->isAcceptingOrders();
    }

    #[Computed]
    public function opensLater(): bool
    {
        return $this->batch->status === BatchStatus::Open && $this->batch->opens_at->isFuture();
    }

    /**
     * The page around the cart still says when orders open, so the whole page reloads once they do.
     */
    public function reloadOnceOpen(): void
    {
        if ($this->accepting) {
            $this->redirect(route('batches.public', $this->batch));
        }
    }

    public function add(int $productId, int $variantId): void
    {
        $product = $this->products->firstWhere('id', $productId);
        $key = "{$productId}-{$variantId}";

        if ($product === null || ! $this->accepting || ! $this->canAdd($product, $key)) {
            return;
        }

        $this->quantities[$key] = ($this->quantities[$key] ?? 0) + 1;
        $this->save();
    }

    public function remove(int $productId, int $variantId): void
    {
        $key = "{$productId}-{$variantId}";

        $this->quantities[$key] = max(0, ($this->quantities[$key] ?? 0) - 1);
        $this->save();
    }

    public function quantityOf(Product $product): int
    {
        return $this->lines->filter(fn (array $line) => $line['product']->is($product))->sum('qty');
    }

    public function canAdd(Product $product, string $key): bool
    {
        $remaining = $product->remainingQuota();

        return ($this->quantities[$key] ?? 0) < self::MAX_PER_ITEM
            && ($remaining === null || $this->quantityOf($product) < $remaining);
    }

    /**
     * Keeps only items that still match a product, in the format the checkout form posts.
     */
    private function save(): void
    {
        $this->quantities = array_filter($this->quantities);
        unset($this->lines);

        $this->quantities = $this->lines->mapWithKeys(fn (array $line) => [
            $line['product']->id.'-'.($line['variant']->id ?? 0) => $line['qty'],
        ])->all();

        session()->put("carts.{$this->batch->id}", $this->lines->map(fn (array $line) => [
            'product_id' => $line['product']->id,
            'variant_id' => $line['variant']?->id,
            'qty' => $line['qty'],
        ])->all());
    }
}; ?>

@php
    $lines = $this->lines;
    $itemCount = $lines->sum('qty');
@endphp

<div
    x-data="{
        offline: false,
        init() {
            this.$wire.$interceptMessage(({ onFailure, onSuccess }) => {
                onFailure(() => this.offline = true)
                onSuccess(() => this.offline = false)
            })
        },
    }"
    x-on:offline.window="offline = true"
    x-on:online.window="offline = false"
    @if ($this->accepting) wire:poll.30s @elseif ($this->opensLater) wire:poll.30s="reloadOnceOpen" @endif
    @class(['space-y-3', 'pb-28' => $this->accepting && $lines->isNotEmpty()])
>
    {{-- A request that fails without a connection shows nothing by itself, so the buyer would keep tapping + with no result. --}}
    <template x-if="offline">
        <div role="alert" class="sticky top-0 z-20 bg-zinc-50 pb-1 dark:bg-zinc-900">
            <flux:callout variant="danger" icon="signal-slash" :heading="__('Connection lost')" :text="__('Stock may be out of date, and your last tap may not have counted. Your cart is saved, so check it once you are back online.')" />
        </div>
    </template>

    @forelse ($this->products as $product)
        @php
            $remaining = $product->remainingQuota();
            $inCart = $this->quantityOf($product);
        @endphp

        <div wire:key="product-{{ $product->id }}" class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
            <div class="flex gap-4 p-4">
                @if ($product->imageUrl())
                    <img src="{{ $product->imageUrl() }}" alt="" class="size-16 shrink-0 rounded-lg object-cover">
                @endif

                <div class="min-w-0 flex-1">
                    <flux:heading>{{ $product->name }}</flux:heading>

                    @if ($remaining === 0)
                        <flux:text class="mt-1">{{ __('Sold out') }}</flux:text>
                    @elseif ($remaining !== null)
                        <flux:text class="mt-1">{{ __(':count left', ['count' => $remaining]) }}</flux:text>
                    @endif

                    @if ($remaining !== null && $inCart > $remaining)
                        <flux:text class="mt-1 flex items-center gap-1 text-red-600 dark:text-red-400">
                            <flux:icon.exclamation-triangle variant="micro" />
                            {{ __('Lower the quantity to :count to check out.', ['count' => $remaining]) }}
                        </flux:text>
                    @endif
                </div>
            </div>

            <div class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($product->variants as $variant)
                    <div wire:key="variant-{{ $variant->id }}" class="flex min-h-15 items-center justify-between gap-3 px-4 py-2">
                        <div class="min-w-0">
                            <flux:text variant="strong">{{ $variant->name }}</flux:text>
                            <flux:text class="tabular-nums">{{ rupiah($product->price + $variant->extra_price) }}</flux:text>
                        </div>

                        @if ($this->accepting)
                            <x-quantity-stepper
                                :product="$product"
                                :variant="$variant"
                                :quantity="$this->quantities[$product->id.'-'.$variant->id] ?? 0"
                                :can-add="$this->canAdd($product, $product->id.'-'.$variant->id)"
                            />
                        @endif
                    </div>
                @empty
                    <div class="flex min-h-15 items-center justify-between gap-3 px-4 py-2">
                        <flux:text variant="strong" class="font-medium tabular-nums">{{ rupiah($product->price) }}</flux:text>

                        @if ($this->accepting)
                            <x-quantity-stepper
                                :product="$product"
                                :quantity="$this->quantities[$product->id.'-0'] ?? 0"
                                :can-add="$this->canAdd($product, $product->id.'-0')"
                            />
                        @endif
                    </div>
                @endforelse
            </div>
        </div>
    @empty
        <flux:callout icon="cube" :heading="__('No products yet')" :text="__('The seller has not added products to this PO.')" />
    @endforelse

    @if ($this->accepting && $lines->isNotEmpty())
        <div class="fixed inset-x-0 bottom-0 z-10 border-t border-zinc-200 bg-white pb-[env(safe-area-inset-bottom)] dark:border-zinc-700 dark:bg-zinc-900">
            <div class="mx-auto flex w-full max-w-xl items-center justify-between gap-4 px-4 py-3">
                <div>
                    <flux:text>{{ trans_choice('{1} :count item|[2,*] :count items', $itemCount, ['count' => $itemCount]) }}</flux:text>
                    <flux:heading size="lg" class="tabular-nums">{{ rupiah($lines->sum(fn ($line) => $line['unit_price'] * $line['qty'])) }}</flux:heading>
                </div>

                <flux:button variant="primary" class="h-11!" :href="route('checkout.create', $batch)">{{ __('Checkout') }}</flux:button>
            </div>
        </div>
    @endif
</div>
