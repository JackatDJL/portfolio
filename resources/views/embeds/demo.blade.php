@php($image = \App\Support\PortfolioEmbed::imageData($project['image']))
<svg class="embed-demo" viewBox="0 0 640 270" width="640" height="270" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <rect width="640" height="270" fill="#101713"/>
    @if($image)
        <image href="{{ $image }}" width="640" height="270" preserveAspectRatio="{{ $project['visual'] === 'prtop' ? 'xMinYMin slice' : 'xMidYMin slice' }}"
            opacity="{{ match ($project['visual']) { 'prtop' => '.78', 'image' => '1', default => '.37' } }}"/>
    @endif
    @if($project['visual'] === 'prtop')
        <g transform="translate(24 164)" font-family="monospace">
            <rect width="592" height="82" rx="8" fill="#101713" stroke="#54665c"/>
            <text x="18" y="33" fill="#eff8f2" font-size="21">prtop <tspan fill="#aab6ae">/ CI</tspan></text>
            <text class="stage-first" x="574" y="33" text-anchor="end" fill="#eff8f2" font-size="20">{{ __('Checks laufen') }}</text>
            <text class="stage-next" opacity="0" x="574" y="33" text-anchor="end" fill="{{ $project['accent'] }}" font-size="20">{{ __('Checks bestanden') }}</text>
            <rect x="18" y="53" width="556" height="5" rx="2" fill="#35443b"/>
            <svg x="18" y="53" width="556" height="5">
                <rect class="progress" width="556" height="5" rx="2" fill="{{ $project['accent'] }}"/>
            </svg>
        </g>
    @elseif($project['visual'] === 'prex')
        <g transform="translate(24 65)" font-family="monospace">
            <rect width="592" height="181" rx="8" fill="#101713" stroke="#54665c"/>
            <text x="20" y="39" fill="#eff8f2" font-size="22">$ prex start web</text>
            <path d="M22 66H570 M22 123H570" stroke="#35443b"/>
            <text x="20" y="101" fill="#eff8f2" font-size="21">Laravel</text>
            <text x="20" y="157" fill="#eff8f2" font-size="21">Vite</text>
            <text x="570" y="101" text-anchor="end" fill="{{ $project['accent'] }}" font-size="21">localhost:38446</text>
            <text class="stage-first" x="570" y="157" text-anchor="end" fill="#eff8f2" font-size="21">{{ __('Freier Port …') }}</text>
            <text class="stage-next" opacity="0" x="570" y="157" text-anchor="end" fill="{{ $project['accent'] }}" font-size="21">localhost:38447</text>
        </g>
    @elseif($project['visual'] === 'ai-ctx')
        <g transform="translate(24 116)" font-family="monospace">
            <rect width="592" height="130" rx="8" fill="#101713" stroke="#54665c"/>
            <text x="20" y="41" fill="#eff8f2" font-size="22">$ ai-ctx init</text>
            <path d="M22 64H570" stroke="#35443b"/>
            <rect class="cursor" x="20" y="78" width="128" height="34" rx="5" fill="{{ $project['accent'] }}" opacity=".22"/>
            <text x="32" y="101" fill="#eff8f2" font-size="20">{{ __('Global') }}</text>
            <text x="164" y="101" fill="#eff8f2" font-size="20">{{ __('Projekt') }}</text>
            <text x="570" y="101" text-anchor="end" fill="{{ $project['accent'] }}" font-size="19">{{ __('Konfiguration') }}</text>
        </g>
    @endif
</svg>
