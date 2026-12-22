<?php

namespace App\Models;

use App\Enums\LoginType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string|null $email
 * @property LoginType $type
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['email', 'type', 'ip_address', 'user_agent'])]
class LoginRecord extends Model
{
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LoginType::class,
        ];
    }

    /**
     * Empty once the account is deleted; the email stays on the record.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The browser and system from the browser's own description, such as "Chrome on Android".
     */
    public function device(): string
    {
        $agent = (string) $this->user_agent;

        // In-app browsers and Edge, Opera and Samsung Internet also name Chrome or Safari, so they are checked first.
        $browser = match (true) {
            str_contains($agent, 'Instagram') => 'Instagram',
            str_contains($agent, 'FBAN') || str_contains($agent, 'FBAV') => 'Facebook',
            str_contains($agent, 'Edg') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox') || str_contains($agent, 'FxiOS') => 'Firefox',
            str_contains($agent, 'Chrome') || str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Safari') => 'Safari',
            default => null,
        };

        // iPhones say "like Mac OS X" and Android says "Linux", so those are checked before Mac and Linux.
        $system = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'CrOS') => 'ChromeOS',
            str_contains($agent, 'Macintosh') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        if ($browser !== null && $system !== null) {
            return __(':browser on :system', ['browser' => $browser, 'system' => $system]);
        }

        return $browser ?? $system ?? __('Unknown device');
    }
}
