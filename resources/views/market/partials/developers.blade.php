@if ($credibility)
<section class="container home-section" aria-labelledby="developers-title">
    <div class="developers">
        <div class="developers-intro">
            <div>
                <div class="eyebrow eyebrow-accent">The team behind the scripts</div>
                <h2 id="developers-title">Built by Experienced Developers. Backed by Real Expertise.</h2>
                <p>With years of hands-on experience in software development, installation, customisation and technical education through SwalafVlog, we understand what it takes to launch and maintain digital products.</p>
                <p>From your first installation to advanced customisation, our development team is available to help you succeed.</p>
                <div class="developers-cta">
                    <a href="{{ route('hire-us') }}" class="btn btn-dark" style="height:48px;padding:0 22px">Hire Our Team</a>
                    @if ($credibility['youtube_url'])<a href="{{ $credibility['youtube_url'] }}" target="_blank" rel="noopener" class="btn btn-outline" style="height:48px;padding:0 22px"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="#E62117" d="M23 7.200a3 3 0 0 0-2.100-2.100C19 4.600 12 4.600 12 4.600s-7 0-8.900.500A3 3 0 0 0 1 7.200 31 31 0 0 0 .500 12 31 31 0 0 0 1 16.800a3 3 0 0 0 2.100 2.100c1.900.500 8.900.500 8.900.500s7 0 8.900-.500a3 3 0 0 0 2.100-2.100 31 31 0 0 0 .500-4.800 31 31 0 0 0-.500-4.800z"/><path fill="#fff" d="M9.700 15.300V8.700l5.800 3.300z"/></svg>Explore Our YouTube Channel</a>@endif
                </div>
                @if ($credibility['facts'])
                    <dl class="developers-facts">@foreach ($credibility['facts'] as $fact)<div><dd>{{ $fact['value'] }}</dd><dt>{{ $fact['label'] }}</dt></div>@endforeach</dl>
                @endif
            </div>
            <ul class="developers-services">
                <li><strong>Installation</strong><span>We put the script on your server and check that it runs.</span></li>
                <li><strong>Customisation</strong><span>New features, integrations and your own branding, with a fixed price agreed first.</span></li>
                <li><strong>Technical support</strong><span>{{ config('support.free_months', 1) }} {{ Str::plural('month', config('support.free_months', 1)) }} of free support with every script, from the people who wrote it.</span></li>
                <li><strong>Free video lessons</strong><span>Installation guides and demos on SwalafVlog, open to everyone.</span></li>
            </ul>
        </div>
        @php $clips = $credibility['tutorials']->map(fn ($video) => ['Installation tutorial', $video])->concat($credibility['demos']->map(fn ($video) => ['Demo video', $video])); @endphp
        @if ($clips->isNotEmpty())
            <div class="developers-videos">
                @foreach ($clips as [$kind, $video])
                    <div><div class="eyebrow">{{ $kind }}@if ($video->product) · {{ $video->product->title }}@endif</div><x-video-player :video="$video" /></div>
                @endforeach
            </div>
        @endif
    </div>
</section>
@endif
