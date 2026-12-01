<?php

namespace App\Listeners;

use App\Enums\LoginType;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

class RecordLogin
{
    public function __construct(private Request $request) {}

    /**
     * Save each sign-up and login with the IP address and browser it came from, for the admin's login history.
     */
    public function handle(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $event->user->loginRecords()->create([
            // Sign-up logs the new account in straight away, so a login by an account made in this request is the sign-up.
            'type' => $event->user->wasRecentlyCreated ? LoginType::SignUp : LoginType::LogIn,
            'ip_address' => $this->request->ip(),
            'user_agent' => $this->request->userAgent(),
        ]);
    }
}
