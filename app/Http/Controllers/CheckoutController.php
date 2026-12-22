<?php

namespace App\Http\Controllers;

use App\Actions\PlaceOrder;
use App\Http\Requests\PlaceOrderRequest;
use App\Models\Batch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

class CheckoutController extends Controller
{
    /**
     * The cart is kept in the session by the batch page. An order form sent after the session expired
     * comes back with the items it carried, and they become the cart again.
     */
    public function create(Request $request, Batch $batch): Response|RedirectResponse
    {
        if (! $request->session()->has("carts.{$batch->id}") && is_array($request->old('items'))) {
            $request->session()->put("carts.{$batch->id}", $this->cartFrom($request->old('items')));
        }

        $lines = $batch->load('store', 'products.variants')->priceItems($request->session()->get("carts.{$batch->id}", []));

        if ($lines->isEmpty() || ! $batch->isAcceptingOrders()) {
            return to_route('batches.public', $batch);
        }

        // Not kept by the browser, so Back after ordering loads the page again and finds the cart empty.
        return response()->view('checkout.create', ['batch' => $batch, 'lines' => $lines])->header('Cache-Control', 'no-store');
    }

    public function store(PlaceOrderRequest $request, Batch $batch, PlaceOrder $placeOrder): RedirectResponse
    {
        $order = $placeOrder($batch, $request->cartItems(), $request->customer(), $request->shownTotal(), $request->shownDownPayment());

        $request->session()->forget("carts.{$batch->id}");

        return redirect()->to(URL::signedRoute('orders.track', $order))->with('status', 'order-placed');
    }

    /**
     * The posted items in the cart's format. Unknown products are dropped later, when the items are priced.
     *
     * @param  array<mixed>  $items
     * @return array<int, array{product_id: int, variant_id: int|null, qty: int}>
     */
    private function cartFrom(array $items): array
    {
        return collect($items)
            ->filter(fn ($item) => is_array($item) && is_numeric($item['product_id'] ?? null) && is_numeric($item['qty'] ?? null))
            ->take(50)
            ->map(fn (array $item) => [
                'product_id' => (int) $item['product_id'],
                'variant_id' => is_numeric($item['variant_id'] ?? null) ? (int) $item['variant_id'] : null,
                'qty' => min(max((int) $item['qty'], 1), 99),
            ])
            ->values()
            ->all();
    }
}
