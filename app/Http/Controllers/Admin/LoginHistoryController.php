<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoginRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LoginHistoryController extends Controller
{
    /**
     * Every sign-up and login, newest first, or only those of one account or one IP address.
     */
    public function __invoke(Request $request): View
    {
        // Without this an account that is gone would list everyone's logins.
        $user = $request->filled('user') ? User::findOrFail($request->integer('user')) : null;
        $ip = is_string($request->query('ip')) ? trim($request->query('ip')) : '';

        return view('admin.logins.index', [
            'user' => $user,
            'ip' => $ip,
            'records' => LoginRecord::query()
                ->when($user, fn (Builder $query, User $user) => $query->whereBelongsTo($user))
                ->when($ip !== '', fn (Builder $query) => $query->where('ip_address', $ip))
                ->with('user')
                ->latest('id')
                ->paginate(50)
                ->withQueryString(),
        ]);
    }
}
