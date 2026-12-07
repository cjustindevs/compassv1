@props(['items' => [], 'title' => 'Needs your attention'])
@php $items = collect($items)->filter(fn ($item) => (int) ($item['count'] ?? 0) > 0)->values(); @endphp
@if($items->isNotEmpty())
    <section class="ui-attention" aria-label="{{ $title }}">
        <h2 class="ui-attention-title">{{ $title }}</h2>
        {{-- One row on desktop: as many columns as there are items (up to 4), so a fourth card never wraps alone. --}}
        <div class="ui-attention-grid" style="--attention-columns: {{ min(4, max(2, $items->count())) }}">
            @foreach($items as $item)
                <a href="{{ $item['href'] }}" class="ui-attention-item ui-attention-item--{{ $item['tone'] ?? 'neutral' }}">
                    <strong class="ui-attention-count">{{ (int) $item['count'] }}</strong>
                    <span class="ui-attention-label">{{ $item['label'] }}</span>
                    <span class="ui-attention-arrow" aria-hidden="true">&rarr;</span>
                </a>
            @endforeach
        </div>
    </section>
@endif
