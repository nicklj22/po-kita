<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SellerController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        return view('admin.sellers.index', [
            'search' => $search,
            'sellers' => User::query()
                ->where('role', Role::Seller)
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")
                    ->orWhereHas('store', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))))
                ->with(['store' => fn ($query) => $query->withCount('batches')])
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }
}
