<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function index(): View
    {
        return view('admin.reviews.index', [
            'reviews' => Review::query()->with('order.batch.store')->latest('id')->paginate(20),
        ]);
    }

    /**
     * For abusive reviews. The seller cannot do this, because then only good ones would stay.
     */
    public function destroy(Review $review): RedirectResponse
    {
        $review->delete();

        return back()->with('status', __('The review of :store was removed.', ['store' => $review->order->batch->store->name]));
    }
}
