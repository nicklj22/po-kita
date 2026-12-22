<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicReportController extends Controller
{
    public function create(Request $request, Store $store): View
    {
        return view('public.report', ['store' => $store->load('user'), 'batch' => $this->batch($request, $store)]);
    }

    /**
     * Goes to the admin's reports page. The seller never sees it.
     */
    public function store(Request $request, Store $store): RedirectResponse
    {
        $input = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:255'],
            'reporter_contact' => ['required', 'string', 'max:255'],
        ], attributes: [
            'reason' => __('reason'),
            'reporter_contact' => __('contact'),
        ]);

        $batch = $this->batch($request, $store);
        $store->reports()->create([...$input, 'batch_id' => $batch?->id]);

        return redirect()
            ->route('stores.report', array_filter(['store' => $store, 'batch' => $batch?->slug]))
            ->with('reported', true);
    }

    /**
     * The PO the buyer came from. A draft or another store's PO is ignored, so the report is about the store.
     */
    private function batch(Request $request, Store $store): ?Batch
    {
        return $store->batches()
            ->where('slug', $request->string('batch')->value())
            ->where('status', '!=', BatchStatus::Draft)
            ->first();
    }
}
