<x-guest-layout>
    <h1 class="auth-title">Forgot your nickname?</h1>
    <div class="mb-4 text-sm text-gray-600">
        Enter the private email you added to your COMPASS account. We email your nickname there. Staff sign in with their work email instead.
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    @if(\App\Http\Controllers\Auth\PasswordResetLinkController::showsDemoLink() && session()->has('demo_nickname'))
        <div class="mb-4 text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-xl p-3" role="status">
            <p class="font-semibold">Demo mode: emails are not sent on this computer.</p>
            <p class="mt-1">{{ session('demo_nickname') ? 'The nickname is '.session('demo_nickname').'.' : 'No Seeker account uses that email.' }}</p>
        </div>
    @endif

    <form method="POST" action="{{ route('nickname.email') }}">
        @csrf
        <div>
            <x-input-label for="email" :value="__('Private email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="email" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 mt-4">
            <a class="text-sm text-gray-600 underline" href="{{ route('login') }}">Back to sign in</a>
            <x-primary-button>Email my nickname</x-primary-button>
        </div>
    </form>
</x-guest-layout>
