<x-guest-layout>
    <h1 class="auth-title">Choose a new password</h1>
    @if($signedIn)
    <div class="mb-4 p-3 bg-amber-50 border border-amber-200 rounded-xl text-amber-900 text-sm" role="status">
        You're signed in as {{ $signedIn['name'] }} ({{ $signedIn['role'] }}) in this browser. Sign out to set the new password for this reset link.
    </div>
    <form method="POST" action="{{ route('password.reset.signout', ['token' => $request->route('token')]) }}">
        @csrf
        <input type="hidden" name="email" value="{{ $request->email }}">
        <x-primary-button>Sign out and continue</x-primary-button>
    </form>
    @else
    <p class="auth-intro">Enter and confirm your new password below.</p>
    <form method="POST" action="{{ route('password.store') }}">
        @csrf

        <!-- Password Reset Token -->
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Sign-in address')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email', $request->email)" required autofocus autocomplete="username" />
            <p class="text-xs text-gray-600 mt-2">Use the address filled in by your reset link. For Seekers, this is the nickname address.</p>
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />
            <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirm Password -->
        <div class="mt-4">
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />

            <x-text-input id="password_confirmation" class="block mt-1 w-full"
                                type="password"
                                name="password_confirmation" required autocomplete="new-password" />

            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button>
                {{ __('Reset Password') }}
            </x-primary-button>
        </div>
    </form>
    @endif
</x-guest-layout>
