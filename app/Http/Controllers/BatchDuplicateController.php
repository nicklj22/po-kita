<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use Illuminate\Http\RedirectResponse;

class BatchDuplicateController extends Controller
{
    public function __invoke(Batch $batch): RedirectResponse
    {
        return to_route('batches.edit', $batch->duplicate())
            ->with('status', __('This is a copy of :title. Check its title, link and dates. It stays a draft until you open it.', ['title' => $batch->title]));
    }
}
