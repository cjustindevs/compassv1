<x-guest-layout>
    <h1 class="auth-title">Reset your password</h1>
    <div class="mb-4 text-sm text-gray-600">
        Enter your verified private recovery email, or your staff account email, to request a password-reset link. Existing Seekers can set up recovery email in Account Settings while signed in.
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    @if(\App\Http\Controllers\Auth\PasswordResetLinkController::showsDemoLink())
        <div class="mb-4 text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-xl p-3" role="status">
            @if(session()->has('demo_reset'))
                @if(session('demo_reset.link'))
                    <p class="font-semibold">Demo mode: emails are not sent on this computer.</p>
                    <p class="mt-1">Open this link to choose a new password:</p>
                    <a class="mt-2 inline-flex font-semibold text-emerald-800 underline break-all" href="{{ session('demo_reset.link') }}" data-demo-reset-link>Reset my password</a>
                @else
                    <p>Demo mode: no active account uses that email.</p>
                @endif
            @else
                <p>Demo mode: the reset link will be shown here instead of being emailed.</p>
            @endif
        </div>
    @endif

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button>
                {{ __('Email Password Reset Link') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
