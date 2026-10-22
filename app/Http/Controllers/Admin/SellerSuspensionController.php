<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class SellerSuspensionController extends Controller
{
    /**
     * A suspended seller is logged out on their next request. Their batches stop taking orders, and their buyers cannot pay.
     */
    public function store(User $seller): RedirectResponse
    {
        $seller->forceFill(['suspended_at' => $seller->suspended_at ?? now()])->save();

        return back()->with('status', __(':name is suspended. Their batches no longer take orders or payments.', ['name' => $seller->name]));
    }

    public function destroy(User $seller): RedirectResponse
    {
        $seller->forceFill(['suspended_at' => null])->save();

        return back()->with('status', __(':name is no longer suspended.', ['name' => $seller->name]));
    }
}
