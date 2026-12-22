<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        if ($request->user()->isAdmin()) {
            return to_route('admin.dashboard');
        }

        $store = $request->user()->store;
        $orders = fn () => Order::query()->whereRelation('batch', 'store_id', $store->id);

        // Orders of a cancelled PO are neither live nor payable, even before the seller cancels each one.
        $liveOrders = fn () => $orders()->active()->whereRelation('batch', 'status', '!=', BatchStatus::Cancelled);

        // Revenue is money received, minus orders the seller has refunded.
        $received = fn () => Payment::query()
            ->where('status', PaymentAttemptStatus::Paid)
            ->whereHas('order', fn (Builder $query) => $query
                ->where('payment_status', '!=', PaymentStatus::Refunded)
                ->whereRelation('batch', 'store_id', $store->id));

        return view('dashboard', [
            'store' => $store,
            'proofCount' => Payment::query()
                ->where('status', PaymentAttemptStatus::Pending)
                ->whereRelation('order.batch', 'store_id', $store->id)
                ->count(),
            'newOrderCount' => $orders()->where('created_at', '>=', now()->subDay())->count(),
            'newOrders' => $orders()->where('created_at', '>=', now()->subDay())->with('batch')->latest()->latest('id')->take(5)->get(),
            'activeBatches' => $store->batches()
                ->whereIn('status', [BatchStatus::Open, BatchStatus::Closed, BatchStatus::Fulfilling])
                ->withCount(['activeOrders', 'unpaidOrders'])
                ->orderBy('closes_at')
                ->orderBy('id')
                ->get(),
            'orderCount' => $liveOrders()->count(),
            'unpaidCount' => $liveOrders()->where('payment_status', PaymentStatus::Unpaid)->count(),
            'revenue' => (int) $received()->sum('amount'),
            'revenueDays' => $this->revenueDays($received()),
        ]);
    }

    /**
     * The last 30 days of revenue, one entry per WIB day, grouped in PHP so it works on any database.
     *
     * @param  Builder<Payment>  $received
     * @return Collection<int, array{date: string, label: string, long: string, amount: int}>
     */
    private function revenueDays(Builder $received): Collection
    {
        $since = now()->subDays(29)->startOfDay();

        $payments = $received->where('paid_at', '>=', $since)->get(['amount', 'paid_at']);

        return collect(range(0, 29))->map(function (int $offset) use ($since, $payments) {
            $day = $since->addDays($offset);

            return [
                'date' => $day->toDateString(),
                'label' => $day->translatedFormat('j M'),
                'long' => $day->translatedFormat('D j M Y'),
                'amount' => $payments
                    ->filter(fn (Payment $payment) => $payment->paid_at?->isSameDay($day) === true)
                    ->sum(fn (Payment $payment) => $payment->amount),
            ];
        });
    }
}
