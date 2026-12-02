<x-admin.layout
    title="Announcements"
    page-title="Announcements"
    page-subtitle="Program announcements to chosen roles"
    active-nav="announcements"
    search-placeholder="Search sessions, helpers, resources, users..."
    :admin="$admin"
>
    @if (session('success'))
        <div class="admin-flash admin-flash-success" role="status" style="margin-bottom:16px">{{ session('success') }}</div>
    @endif
    @include('partials.announcements-manage')
</x-admin.layout>
