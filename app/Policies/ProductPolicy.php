<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ProductPolicy
{
    /**
     * Determine whether the user can update the product.
     */
    public function update(User $user, Product $product): bool
    {
        return $product->batch->store_id === $user->store?->id;
    }

    /**
     * A product that has been ordered stays, so past orders and the recap keep their items.
     * Lists load `withExists('orderItems')` to skip a query per product.
     */
    public function delete(User $user, Product $product): Response
    {
        if (! $this->update($user, $product)) {
            return Response::deny();
        }

        return ($product->order_items_exists ?? $product->orderItems()->exists())
            ? Response::deny(__('This product has orders, so it cannot be deleted.'))
            : Response::allow();
    }
}
