<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderLookupController extends Controller
{
    /**
     * Wrong tries per order code in an hour. The last four digits have only 10,000 combinations,
     * so a code seen in someone's screenshot must not be enough to guess the rest.
     */
    private const MAX_WRONG_TRIES = 10;

    public function create(): View
    {
        return view('orders.lookup');
    }

    /**
     * Gives a buyer who lost the order link a new one. The answer never says which of the two was wrong.
     *
     * @throws ValidationException when nothing matches, or the code had too many wrong tries
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['code' => Str::upper((string) preg_replace('/[\s-]/', '', $request->string('code')->value()))]);

        $input = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'last_digits' => ['required', 'digits:4'],
        ], attributes: [
            'code' => __('order code'),
            'last_digits' => __('last 4 digits'),
        ]);

        $key = 'order-lookup:'.$input['code'];

        // Counted before the numbers are compared, so tries sent at the same moment cannot all slip under the limit.
        if (RateLimiter::hit($key, 3600) > self::MAX_WRONG_TRIES) {
            throw ValidationException::withMessages(['code' => __('Too many wrong tries for this order code. Try again in an hour, or ask the seller for your order link.')]);
        }

        $order = Order::where('code', $input['code'])->first();

        if ($order === null || ! hash_equals(substr($order->customer_whatsapp, -4), $input['last_digits'])) {
            throw ValidationException::withMessages(['code' => __('No order matches this code and number. Check both, then try again.')]);
        }

        RateLimiter::decrement($key, 3600);

        return redirect()->to(URL::signedRoute('orders.track', $order));
    }
}
