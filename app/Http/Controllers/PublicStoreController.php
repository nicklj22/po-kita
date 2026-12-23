<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Models\Review;
use App\Models\Store;
use Illuminate\View\View;

class PublicStoreController extends Controller
{
    public function __invoke(Store $store): View
    {
        $reviews = fn () => Review::query()->whereRelation('order.batch', 'store_id', $store->id);

        return view('public.store', [
            'store' => $store->load('user'),
            'batches' => $store->batches()
                ->where('status', BatchStatus::Open)
                ->where('closes_at', '>', now())
                ->oldest('closes_at')
                ->get(),
            'averageRating' => (float) $reviews()->avg('rating'),
            'reviews' => $reviews()->with('order.batch')->latest('id')->paginate(10)->fragment('reviews-heading'),
        ]);
    }
}
