@extends($layout)
@section('title', 'COMPASS - Announcement')
@section('heading', 'Announcement')

@section('content')
<style>
    .ann-read { max-width: 760px; padding: 26px 28px; border-radius: 18px; border: 1px solid #e4e8ee; background: #fff; }
    .ann-read-kicker { display: inline-flex; align-items: center; gap: 6px; margin: 0 0 10px; font-size: 13px; font-weight: 600; color: #087341; }
    .ann-read-title { margin: 0; font-size: 24px; line-height: 1.3; font-weight: 700; color: #111827; overflow-wrap: anywhere; }
    .ann-read-meta { margin: 6px 0 0; font-size: 13px; color: #6b7280; }
    .ann-read-body { margin: 18px 0 0; font-size: 16px; line-height: 1.7; color: #1f2937; white-space: pre-line; overflow-wrap: anywhere; }
    @media (max-width: 600px) { .ann-read { padding: 20px 18px; } .ann-read-title { font-size: 20px; } }
</style>
<article class="ann-read">
    <p class="ann-read-kicker"><x-ui-icon name="megaphone" :size="16" /> Program announcement</p>
    <p class="ann-read-title" role="heading" aria-level="1">{{ $announcement->title }}</p>
    <p class="ann-read-meta">{{ $announcement->created_at->timezone('Asia/Manila')->format('F j, Y g:i A') }} · From {{ $announcement->author_role === 'admin' ? 'the COMPASS Administrator' : ($announcement->author?->name ?? 'your Adviser') }}</p>
    <div class="ann-read-body">{{ $announcement->message }}</div>
</article>
@endsection
