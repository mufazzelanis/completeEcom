<?php

namespace App\Http\Controllers;

use App\Models\LoginActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SecurityController extends Controller
{
    public function index()
    {
        $activities = collect();

        if (Schema::hasTable('login_activities')) {
            $activities = LoginActivity::where('user_id', auth()->id())
                ->latest('created_at')
                ->take(20)
                ->get();
        }

        return view('account.security.index', compact('activities'));
    }

    /**
     * Ends every other session of this account. Sessions live in the database
     * (SESSION_DRIVER=database), so the other devices' rows are deleted. The
     * remember-me token is cycled too, or a "remember me" cookie on another
     * device would sign it straight back in. This device stays signed in.
     */
    public function signOutOthers(Request $request)
    {
        $user = $request->user();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->getAuthIdentifier())
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        $user->setRememberToken(Str::random(60));
        $user->save();

        return back()->with('success', 'Signed out of all other devices.');
    }
}
