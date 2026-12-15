        <section class="cm-card" aria-labelledby="ecHotlinesTitle">
            <h2 id="ecHotlinesTitle">Emergency hotlines</h2>
            <ul class="ec-hotlines">
                <li><span><strong>Emergency services</strong><small>Police, fire and ambulance</small></span><a href="tel:911">911</a></li>
                <li><span><strong>NCMH crisis line</strong><small>Free, 24/7</small></span><a href="tel:1553">1553</a></li>
                @foreach($hotlines as $hotline)
                    @continue(in_array(preg_replace('/\D/', '', $hotline->hotline), ['911', '1553'], true))
                    <li><span><strong>{{ $hotline->agency_name }}</strong>@if($hotline->description)<small>{{ \Illuminate\Support\Str::limit($hotline->description, 70) }}</small>@endif</span><a href="tel:{{ preg_replace('/[^+0-9]/', '', $hotline->hotline) }}">{{ $hotline->hotline }}</a></li>
                @endforeach
            </ul>
        </section>
