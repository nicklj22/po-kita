<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int $batch_id
 * @property string $name
 * @property string|null $image_path
 * @property int $price
 * @property int|null $quota
 * @property int|string|null $held_quantity
 * @property int|string|null $committed_quantity
 * @property bool|null $order_items_exists
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'image_path', 'price', 'quota'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'quota' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Items in orders that still hold quota.
     *
     * @return HasMany<OrderItem, $this>
     */
    public function heldOrderItems(): HasMany
    {
        return $this->orderItems()->whereHas('order', fn (Builder $orders) => $orders->active());
    }

    /**
     * Items in orders with the down payment or the full amount received, for the batch recap and the early close.
     *
     * @return HasMany<OrderItem, $this>
     */
    public function committedOrderItems(): HasMany
    {
        return $this->orderItems()->whereHas('order', fn (Builder $orders) => $orders->committed());
    }

    /**
     * Adds `held_quantity`, the quantity that still holds quota.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withHeldQuantity(Builder $query): void
    {
        $query->withSum('heldOrderItems as held_quantity', 'qty');
    }

    /**
     * Adds `committed_quantity`, the quantity in orders with money received.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withCommittedQuantity(Builder $query): void
    {
        $query->withSum('committedOrderItems as committed_quantity', 'qty');
    }

    /**
     * Null means unlimited. Needs the `withHeldQuantity()` scope.
     */
    public function remainingQuota(): ?int
    {
        return $this->quota === null ? null : max(0, $this->quota - (int) $this->held_quantity);
    }

    /**
     * Takes the same row lock as checkout, so an order placed after the policy check stops the delete.
     *
     * @throws ValidationException when an order includes the product
     */
    public function deleteUnlessOrdered(): void
    {
        DB::transaction(function () {
            self::query()->lockForUpdate()->findOrFail($this->id);

            if ($this->orderItems()->exists()) {
                throw ValidationException::withMessages(['product' => __('This product has orders, so it cannot be deleted.')]);
            }

            $this->delete();
        });
    }

    public function imageUrl(): ?string
    {
        return $this->image_path === null ? null : Storage::disk('public')->url($this->image_path);
    }

    /**
     * A second file, so deleting one product does not take the image away from the other.
     */
    public function copyImage(): ?string
    {
        if ($this->image_path === null) {
            return null;
        }

        $path = 'products/'.Str::random(40).'.'.pathinfo($this->image_path, PATHINFO_EXTENSION);

        return Storage::disk('public')->copy($this->image_path, $path) ? $path : null;
    }
}
