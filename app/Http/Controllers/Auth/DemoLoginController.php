<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\DemoAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class DemoLoginController extends Controller
{
    /**
     * Sign in as an active seeded demo account in local/testing environments only.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $validated = $request->validate([
            'email' => ['required', 'email', Rule::in(DemoAccounts::emails())],
        ]);

        $user = User::query()
            ->where('email', $validated['email'])
            ->where('status_akun', AccountStatus::Aktif)
            ->first();

        abort_if($user === null, 404);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget('pending_verification_email');

        return redirect()->intended(route($user->dashboardRouteName(), absolute: false));
    }
}
