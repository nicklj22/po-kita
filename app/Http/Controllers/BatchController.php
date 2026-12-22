<?php

namespace App\Http\Controllers;

use App\Http\Requests\BatchRequest;
use App\Models\Batch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BatchController extends Controller
{
    public function index(Request $request): View
    {
        return view('batches.index', [
            'batches' => $request->user()->store->batches()
                ->withCount(['products', 'orders'])
                ->latest('opens_at')
                ->latest('id')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('batches.create');
    }

    public function store(BatchRequest $request): RedirectResponse
    {
        $batch = $request->user()->store->batches()->create(['dp_value' => 0, ...$request->validated()]);

        return to_route('batches.show', $batch)->with('status', __('Batch created. Add its products, then open it for orders.'));
    }

    public function show(Batch $batch): View
    {
        return view('batches.show', ['batch' => $batch->load([
            'products' => fn ($products) => $products->orderBy('id')->withExists('orderItems'),
            'products.variants' => fn ($variants) => $variants->orderBy('id'),
            'updates' => fn ($updates) => $updates->latest('id'),
        ])]);
    }

    public function edit(Batch $batch): View
    {
        return view('batches.edit', ['batch' => $batch]);
    }

    public function update(BatchRequest $request, Batch $batch): RedirectResponse
    {
        // A batch past its closing time already counts as closed, and a closed batch does not reopen. Saved first,
        // so a new closing time cannot reopen it just because the hourly job has not run yet.
        if ($batch->displayStatus() !== $batch->status) {
            $batch->updateStatus($batch->displayStatus());
        }

        $batch->update(['dp_value' => 0, ...$request->validated()]);

        return to_route('batches.show', $batch)->with('status', __('Batch saved.'));
    }
}
