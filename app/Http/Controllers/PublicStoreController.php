<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Models\Store;
use Illuminate\View\View;

class PublicStoreController extends Controller
{
    public function __invoke(Store $store): View
    {
        return view('public.store', [
            'store' => $store->load('user'),
            'batches' => $store->batches()
                ->where('status', BatchStatus::Open)
                ->where('closes_at', '>', now())
                ->oldest('closes_at')
                ->get(),
        ]);
    }
}
