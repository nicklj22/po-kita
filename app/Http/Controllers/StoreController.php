<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateStoreRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class StoreController extends Controller
{
    public function edit(Request $request): View
    {
        return view('store.edit', ['store' => $request->user()->store]);
    }

    public function update(UpdateStoreRequest $request): RedirectResponse
    {
        $store = $request->user()->store ?? $request->user()->store()->make();
        $oldLogo = $store->logo_path;

        $store->fill($request->safe()->only(['name', 'slug']));

        $logo = $request->validated('logo');

        if ($logo instanceof UploadedFile) {
            $path = $logo->store('logos', 'public');

            if ($path === false) {
                return back()->withInput()->withErrors(['logo' => __('The logo could not be saved. Please try again.')]);
            }

            $store->logo_path = $path;
        }

        $store->save();

        if ($oldLogo !== null && $oldLogo !== $store->logo_path) {
            Storage::disk('public')->delete($oldLogo);
        }

        return $store->wasRecentlyCreated
            ? to_route('payment-methods.index')->with('status', __('Your store is ready. Now add how buyers can pay you.'))
            : to_route('store.edit')->with('status', __('Store profile saved.'));
    }
}
