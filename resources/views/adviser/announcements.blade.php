@extends('layouts.app')
@section('title', 'COMPASS - Announcements')

@section('content')
    <x-ui.page-header title="Announcements" description="Read announcements from the Administrator, and send your own to your Helpers and the Moderators." />
    @if (session('success'))
        <div class="flash-success" role="status" style="margin-bottom:16px">{{ session('success') }}</div>
    @endif
    @include('partials.announcements-manage', ['tabbed' => true])
@endsection
