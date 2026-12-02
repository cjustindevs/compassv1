{{-- Project Dial-a-Friend history (config/pdaf.php) as a simple list for the landing page timeline. --}}
<ol class="{{ $class ?? 'pdaf-history' }}">
    @foreach(config('pdaf.history') as $step)
        <li><b>{{ $step['label'] }}</b><h3>{{ $step['title'] }}</h3><p>{{ $step['text'] }}</p></li>
    @endforeach
</ol>
