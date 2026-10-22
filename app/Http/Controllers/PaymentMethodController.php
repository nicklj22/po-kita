<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethodType;
use App\Http\Requests\PaymentMethodRequest;
use App\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class PaymentMethodController extends Controller
{
    public function index(Request $request): View
    {
        return view('payment-methods.index', [
            'paymentMethods' => $request->user()->store->paymentMethods()->oldest('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('payment-methods.create');
    }

    public function store(PaymentMethodRequest $request): RedirectResponse
    {
        return $this->save($request, $request->user()->store->paymentMethods()->make());
    }

    public function edit(PaymentMethod $paymentMethod): View
    {
        return view('payment-methods.edit', ['paymentMethod' => $paymentMethod]);
    }

    public function update(PaymentMethodRequest $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        return $this->save($request, $paymentMethod);
    }

    public function destroy(PaymentMethod $paymentMethod): RedirectResponse
    {
        $paymentMethod->delete();

        if ($paymentMethod->qris_image_path !== null) {
            Storage::disk('public')->delete($paymentMethod->qris_image_path);
        }

        return to_route('payment-methods.index')->with('status', __('Payment account deleted.'));
    }

    private function save(PaymentMethodRequest $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        $oldImage = $paymentMethod->qris_image_path;

        $paymentMethod->fill(['account_number' => null, ...$request->safe()->except('qris_image')]);

        if ($paymentMethod->type !== PaymentMethodType::Qris) {
            $paymentMethod->qris_image_path = null;
        }

        $image = $request->validated('qris_image');

        if ($image instanceof UploadedFile) {
            $path = $image->store('qris', 'public');

            if ($path === false) {
                return back()->withInput()->withErrors(['qris_image' => __('The QRIS image could not be saved. Please try again.')]);
            }

            $paymentMethod->qris_image_path = $path;
        }

        $paymentMethod->save();

        if ($oldImage !== null && $oldImage !== $paymentMethod->qris_image_path) {
            Storage::disk('public')->delete($oldImage);
        }

        return to_route('payment-methods.index')->with('status', __('Payment account saved.'));
    }
}
