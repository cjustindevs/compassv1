@extends('layouts.app')
@section('title', 'COMPASS - Announcements')

@section('content')
    <x-ui.page-header title="Announcements" description="Send program announcements to your Helpers and to the Moderators." />
    @if (session('success'))
        <div class="flash-success" role="status" style="margin-bottom:16px">{{ session('success') }}</div>
    @endif
    @include('partials.announcements-manage')
@endsection
