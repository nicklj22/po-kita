<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BatchStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\ReportStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Payment;
use App\Models\Report;
use App\Models\Store;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $sellers = fn () => User::query()->where('role', Role::Seller);
        $received = fn () => Payment::query()->where('status', PaymentAttemptStatus::Paid);

        return view('admin.dashboard', [
            'openReportCount' => Report::query()->where('status', ReportStatus::Open)->count(),
            'sellerCount' => $sellers()->count(),
            'verifiedCount' => Store::query()->whereNotNull('verified_at')->count(),
            'suspendedCount' => $sellers()->whereNotNull('suspended_at')->count(),
            'activeBatchCount' => Batch::query()
                ->whereIn('status', [BatchStatus::Open, BatchStatus::Closed, BatchStatus::Fulfilling])
                ->count(),
            'paymentCount' => $received()->count(),
            'paymentTotal' => (int) $received()->sum('amount'),
        ]);
    }
}
