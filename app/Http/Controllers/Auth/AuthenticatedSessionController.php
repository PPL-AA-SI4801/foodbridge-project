<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AccountStatus;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Support\DemoAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        $pendingVerificationUser = null;
        $needsCompleteness = false;
        $isReverification = false;
        $completenessNote = null;
        $email = session('pending_verification_email');
        $demoAccounts = collect();

        if (app()->environment(['local', 'testing'])) {
            $availableDemoUsers = User::query()
                ->whereIn('email', DemoAccounts::emails())
                ->where('status_akun', AccountStatus::Aktif)
                ->get(['email', 'nama'])
                ->keyBy('email');

            $demoAccounts = collect(DemoAccounts::options())
                ->filter(fn (array $account): bool => $availableDemoUsers->has($account['email']))
                ->map(fn (array $account): array => [
                    ...$account,
                    'label' => $availableDemoUsers->get($account['email'])->nama ?: $account['label'],
                ])
                ->values();
        }

        if (is_string($email) && $email !== '') {
            $user = User::where('email', $email)->first();

            if ($user !== null && $user->status_akun === AccountStatus::Menunggu) {
                $pendingVerificationUser = $user;
                $needsCompleteness = $user->verificationDocuments()
                    ->where('status', VerificationStatus::PerluKelengkapan)
                    ->exists();
                $isReverification = $user->verificationDocuments()
                    ->where('status', VerificationStatus::Ditolak)
                    ->exists();
                $completenessNote = $user->verificationDocuments()
                    ->where('status', VerificationStatus::PerluKelengkapan)
                    ->latest('id')
                    ->value('catatan');
            }
        }

        return view('auth.login', [
            'pendingVerificationUser' => $pendingVerificationUser,
            'needsCompleteness' => $needsCompleteness,
            'isReverification' => $isReverification,
            'completenessNote' => $completenessNote,
            'demoAccounts' => $demoAccounts,
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();
        $request->session()->forget('pending_verification_email');

        $redirect = $request->user()->dashboardRouteName();

        return redirect()->intended(route($redirect, absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
