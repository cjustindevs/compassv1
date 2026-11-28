@extends('layouts.auth')

@section('title', 'COMPASS - Request sent')
@section('subtitle', 'Staff account request')

@section('content')
    <h1 class="auth-title">Request sent</h1>
    <p class="auth-intro">Your {{ $role ? $role.' ' : '' }}account is waiting for an Administrator to approve it. We will email you when it is approved, and then you can sign in.</p>
    <a href="{{ route('login') }}" class="btn-primary w-full py-3 rounded-xl text-white font-semibold inline-flex justify-center">Go to sign in</a>
@endsection
