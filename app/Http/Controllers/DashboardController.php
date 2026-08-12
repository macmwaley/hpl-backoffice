<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Confirms role/branch_id are actually usable post-login: the landing page
 * reflects who's logged in (role, branch scope) rather than being generic.
 * No per-role content beyond that yet — there's no document index/listing
 * to link to (that's the second piece of this M1 cleanup), so this is
 * deliberately thin.
 */
class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('dashboard', [
            'user' => $user,
            'branchScopeLabel' => $user->branch_id === null
                ? 'All branches'
                : $user->branch?->code,
        ]);
    }
}
