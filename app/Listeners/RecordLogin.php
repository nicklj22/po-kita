<?php

namespace App\Listeners;

use App\Enums\LoginType;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RecordLogin
{
    public function __construct(private Request $request) {}

    /**
     * Save each sign-up and login with the IP address and browser it came from, for the admin's login history.
     * A suspended seller is logged out again at once, and a "Remember me" cookie signs in without anyone
     * typing a password, so neither counts as a login.
     */
    public function handle(Login $event): void
    {
        $guard = Auth::guard($event->guard);

        if (! $event->user instanceof User
            || $event->user->suspended_at !== null
            || ($guard instanceof SessionGuard && $guard->viaRemember())) {
            return;
        }

        $event->user->loginRecords()->create([
            'email' => $event->user->email,
            // Sign-up logs the new account in straight away, so a login by an account made in this request is the sign-up.
            'type' => $event->user->wasRecentlyCreated ? LoginType::SignUp : LoginType::LogIn,
            'ip_address' => $this->request->ip(),
            'user_agent' => $this->request->userAgent(),
        ]);
    }
}
