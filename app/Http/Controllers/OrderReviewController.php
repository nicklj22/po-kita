<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReviewRequest;
use App\Models\Order;
use App\Notifications\NewReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;

class OrderReviewController extends Controller
{
    /**
     * Saves or changes the buyer's review. The seller hears only about a new one.
     */
    public function __invoke(ReviewRequest $request, Order $order): RedirectResponse
    {
        $review = $order->saveReview($request->integer('rating'), $request->validated('comment'));

        if ($review->wasRecentlyCreated) {
            $order->batch->store->user->notify(new NewReview($review));
        }

        return redirect(URL::signedRoute('orders.track', $order))->with('status', 'review-saved');
    }
}
