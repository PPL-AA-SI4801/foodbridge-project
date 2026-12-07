<x-guest-layout title="Masuk">
    <div class="mb-8">
        <h1 class="text-2xl font-semibold tracking-tight text-foreground">{{ __('Selamat datang kembali') }}</h1>
        <p class="mt-1.5 text-sm text-muted-foreground">
            {{ __('Masuk untuk melanjutkan berbagi dan menyelamatkan makanan.') }}
        </p>
    </div>

    <!-- Session Status -->
    @if (! empty($pendingVerificationUser))
        @include('auth.partials.verification-status-card', ['needsCompleteness' => ! empty($needsCompleteness), 'isReverification' => ! empty($isReverification), 'statusAkun' => $pendingVerificationUser->status_akun->value, 'completenessNote' => $completenessNote ?? null])
    @else
        <x-auth-session-status class="mb-5" :status="session('status')" />
    @endif

    @if ($errors->has('account_status'))
        <div role="alert" class="mb-5 flex items-start gap-3 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <x-icon name="triangle-alert" class="mt-0.5 h-4 w-4 shrink-0" />
            <p class="font-medium">{{ $errors->first('account_status') }}</p>
        </div>
    @endif


    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf

        <!-- Email Address -->
        <div>
            <label for="email" class="block text-sm font-medium text-foreground">{{ __('Alamat Email') }}</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                    placeholder="nama@email.com" spellcheck="false" dusk="login-email"
                    class="mt-1.5 block w-full rounded-md border border-input bg-white px-3.5 py-2.5 text-sm text-foreground shadow-none transition-[border-color,box-shadow] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] placeholder:text-muted-foreground focus:border-primary focus:ring-1 focus:ring-primary" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div>
            <label for="password" class="block text-sm font-medium text-foreground">{{ __('Kata Sandi') }}</label>

            <div class="mt-1.5">
                <x-password-input id="password" name="password" autocomplete="current-password" required dusk="login-password" />
            </div>

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <x-button type="submit" size="md" class="btn-block" dusk="login-submit">
            <x-slot:icon>
                <x-icon name="log-in" />
            </x-slot:icon>
            {{ __('Masuk') }}
        </x-button>
    </form>

    <div class="mt-8">
        <div class="flex items-center gap-3">
            <span class="h-px flex-1 bg-border"></span>
            <span class="text-xs uppercase tracking-wide text-muted-foreground">{{ __('atau') }}</span>
            <span class="h-px flex-1 bg-border"></span>
        </div>

        <p class="mt-5 text-center text-sm text-muted-foreground">{{ __('Belum punya akun?') }}</p>

        <div class="mt-2">
            <x-button href="{{ route('register') }}" size="md" class="btn-block btn-secondary">
                <x-slot:icon>
                    <x-icon name="user-plus" />
                </x-slot:icon>
                {{ __('Buat akun baru') }}
            </x-button>
        </div>
    </div>
</x-guest-layout>
