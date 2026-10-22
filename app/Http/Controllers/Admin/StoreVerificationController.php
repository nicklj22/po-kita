<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class StoreVerificationController extends Controller
{
    public function store(User $seller): RedirectResponse
    {
        $store = $seller->store()->firstOrFail();
        $store->forceFill(['verified_at' => $store->verified_at ?? now()])->save();

        return back()->with('status', __(':store now shows the Verified badge.', ['store' => $store->name]));
    }

    public function destroy(User $seller): RedirectResponse
    {
        $store = $seller->store()->firstOrFail();
        $store->forceFill(['verified_at' => null])->save();

        return back()->with('status', __(':store no longer shows the Verified badge.', ['store' => $store->name]));
    }
}
