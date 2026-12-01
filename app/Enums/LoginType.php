<?php

namespace App\Enums;

enum LoginType: string
{
    case SignUp = 'sign_up';
    case LogIn = 'log_in';

    public function label(): string
    {
        return match ($this) {
            self::SignUp => __('Signed up'),
            self::LogIn => __('Logged in'),
        };
    }
}
