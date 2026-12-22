<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UnavailableItemsController extends Controller
{
    /**
     * Saves how many pieces of each item the seller could not buy.
     */
    public function __invoke(Request $request, Order $order): RedirectResponse
    {
        $rules = $order->items->mapWithKeys(fn ($item) => ["unavailable.{$item->id}" => ['required', 'integer', 'min:0', "max:{$item->qty}"]]);
        $names = $order->items->mapWithKeys(fn ($item) => ["unavailable.{$item->id}" => $item->item_name]);

        $quantities = $request->validate($rules->all(), attributes: $names->all())['unavailable'];
        $order->setUnavailable(array_map(intval(...), $quantities));

        return back()->with('status', __('Items of order :code saved. The new total is :total.', ['code' => $order->code, 'total' => rupiah($order->total())]));
    }
}
