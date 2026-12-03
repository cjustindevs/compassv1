<x-admin.layout title="Performance Analytics" page-title="Performance Analytics" page-subtitle="Program indicators and trends" :admin="$admin" active-nav="performance-analytics" :search-action="route('admin.users')" search-placeholder="Search user accounts...">
    @include('analytics.content')
</x-admin.layout>
