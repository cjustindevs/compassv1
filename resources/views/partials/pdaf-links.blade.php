{{-- Project Dial-a-Friend's official accounts (config/pdaf.php), as used on the landing page. --}}
<ul class="{{ $class ?? 'pdaf-links' }}" aria-label="Project Dial-a-Friend accounts">
    @foreach(config('pdaf.links') as $link)
        <li><a href="{{ $link['url'] }}" @if($link['external']) target="_blank" rel="noopener noreferrer" @endif>
            @include('partials.pdaf-icon', ['name' => $link['icon']])
            <span><strong>{{ $link['name'] }}</strong><small>{{ $link['handle'] }}</small></span>@if($link['external'])<span class="sr-only">(opens in a new tab)</span>@endif</a></li>
    @endforeach
</ul>
