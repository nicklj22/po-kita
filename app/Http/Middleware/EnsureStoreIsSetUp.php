<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStoreIsSetUp
{
    /**
     * Sends a seller who has no store yet to the store form.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->role === Role::Seller && $user->store === null) {
            return redirect()->route('store.edit');
        }

        return $next($request);
    }
}
