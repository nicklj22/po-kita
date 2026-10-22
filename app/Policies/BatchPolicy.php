<?php

namespace App\Policies;

use App\Models\Batch;
use App\Models\User;

class BatchPolicy
{
    /**
     * Determine whether the user can update the batch and its products.
     */
    public function update(User $user, Batch $batch): bool
    {
        return $batch->store_id === $user->store?->id;
    }
}
