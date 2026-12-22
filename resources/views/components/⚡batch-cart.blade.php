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
    @class(['vstack gap-3', 'pb-5 mb-5' => $this->accepting && $lines->isNotEmpty()])
>
    {{-- A request that fails without a connection shows nothing by itself, so the buyer would keep tapping + with no result. --}}
    <template x-if="offline">
        <div class="sticky-top pt-2">
            <x-notice color="danger" icon="wifi-off" :heading="__('Connection lost')" :text="__('Stock may be out of date, and your last tap may not have counted. Your cart is saved, so check it once you are back online.')" />
        </div>
    </template>

    <div @class(['row row-cols-md-3 g-3', 'row-cols-1' => $this->products->count() === 1, 'row-cols-2' => $this->products->count() !== 1])>
        @forelse ($this->products as $product)
            @php
                $remaining = $product->remainingQuota();
                $inCart = $this->quantityOf($product);
            @endphp

            <div wire:key="product-{{ $product->id }}" class="col">
                <div id="product-{{ $product->id }}" class="card product-card h-100">
                    <div class="card-body d-flex flex-column gap-2 p-2 p-md-3">
                        <div @class(['arch d-flex align-items-center justify-content-center', 'opacity-50' => $remaining === 0])>
                            @if ($product->imageUrl())
                                <button type="button" class="arch-button w-100 h-100" data-bs-toggle="modal" data-bs-target="#photo" data-photo="{{ $product->imageUrl() }}" data-name="{{ $product->name }}" aria-label="{{ __('Show a larger photo of :name', ['name' => $product->name]) }}">
                                    <img src="{{ $product->imageUrl() }}" alt="" width="600" height="600" loading="lazy">
                                </button>
                            @else
                                <i class="bi bi-bag fs-1" aria-hidden="true"></i>
                            @endif
                        </div>

                        <div class="px-1">
                            <h2 class="h3 text-break">{{ $product->name }}</h2>

                            @if ($remaining === 0)
                                <x-status>{{ __('Sold out') }}</x-status>
                            @elseif ($remaining !== null && $remaining <= 5)
                                <x-status color="warning">{{ __(':count left', ['count' => $remaining]) }}</x-status>
                            @elseif ($remaining !== null)
                                <p class="font-monospace small text-body-secondary">{{ __(':count left', ['count' => $remaining]) }}</p>
                            @endif

                            @if ($remaining !== null && $inCart > $remaining)
                                <p class="small text-danger-emphasis mt-1">{{ $remaining === 0 ? __('Sold out. Remove it to check out.') : __('Lower the quantity to :count to check out.', ['count' => $remaining]) }}</p>
                            @endif
                        </div>

                        <div class="mt-auto vstack gap-3 flex-grow-0">
                            @forelse ($product->variants as $variant)
                                <div wire:key="variant-{{ $variant->id }}" class="vstack gap-2">
                                    <p class="px-1 lh-sm">{{ $variant->name }}<br><strong>{{ rupiah($product->price + $variant->extra_price) }}</strong></p>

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
                                <p class="px-1 fw-bold">{{ rupiah($product->price) }}</p>

                                @if ($this->accepting)
                                    <x-quantity-stepper
                                        :product="$product"
                                        :quantity="$this->quantities[$product->id.'-0'] ?? 0"
                                        :can-add="$this->canAdd($product, $product->id.'-0')"
                                    />
                                @endif
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <x-notice icon="box-seam" :heading="__('No products yet')" :text="__('The seller has not added products to this PO.')" />
            </div>
        @endforelse
    </div>

    @if ($this->accepting && $lines->isNotEmpty())
        <div class="fixed-bottom frame">
            <div class="card card-bar">
                <div class="card-body d-flex align-items-center justify-content-between gap-3 py-2 ps-4 pe-2">
                    <div class="lh-sm">
                        <p class="font-monospace small text-body-secondary">{{ trans_choice('{1} :count item|[2,*] :count items', $itemCount, ['count' => $itemCount]) }}</p>
                        <p class="fw-bold fs-5" data-bump>{{ rupiah($lines->sum(fn ($line) => $line['unit_price'] * $line['qty'])) }}</p>
                    </div>

                    <x-next-link href="{{ route('checkout.create', $batch) }}">{{ __('Checkout') }}</x-next-link>
                </div>
            </div>
        </div>
    @endif
</div>
