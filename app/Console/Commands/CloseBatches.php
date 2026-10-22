<?php

namespace App\Console\Commands;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Notifications\BatchClosed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

#[Signature('batches:close')]
#[Description('Close open batches whose closing time has passed or whose products have all sold out')]
class CloseBatches extends Command
{
    /**
     * Checkout already refuses these batches, so this only tidies the status and tells the seller.
     */
    public function handle(): void
    {
        $closed = 0;

        Batch::query()
            ->where('status', BatchStatus::Open)
            ->with(['store.user', 'products' => fn ($products) => $products->withCommittedQuantity()])
            ->lazyById()
            ->each(function (Batch $batch) use (&$closed) {
                $early = $batch->closes_at->isFuture();

                if ($early && ! $batch->isSoldOut()) {
                    return;
                }

                try {
                    $batch->updateStatus(BatchStatus::Closed);
                } catch (ValidationException) {
                    return; // The seller changed it after it was loaded.
                }

                $batch->store->user->notify(new BatchClosed($batch->withoutRelations(), soldOut: $early));
                $closed++;
            });

        $this->components->info(trans_choice('{0} No batches to close.|{1} Closed 1 batch.|[2,*] Closed :count batches.', $closed));
    }
}
