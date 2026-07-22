@php
    /** @var array{eyebrow:string, headline:string, subline:string, palette:array<int, string>, accent:string, layout:string, tiles:array<int, string>} $visual */
    /** @var bool $compact */

    $palette = $visual['palette'];
    $paper = $palette[0] ?? '#F8FAFC';
    $soft = $palette[1] ?? '#CBD5E1';
    $accent = $palette[2] ?? '#F59E0B';
    $ink = $palette[3] ?? '#0F172A';
    $layout = preg_replace('/[^a-z0-9_-]/', '', (string) ($visual['layout'] ?? 'catalog')) ?: 'catalog';
@endphp

<div
    class="theme-homepage-mock theme-mock-layout-{{ $layout }}"
    style="--theme-paper: {{ $paper }}; --theme-soft: {{ $soft }}; --theme-accent: {{ $accent }}; --theme-ink: {{ $ink }};"
>
    <div class="theme-mock-nav">
        <div class="theme-mock-logo"></div>
        <div class="theme-mock-links" aria-hidden="true">
            <span></span>
            <span></span>
            <span></span>
        </div>
    </div>

    <div class="theme-mock-hero">
        <div class="theme-mock-hero-copy">
            <div class="theme-mock-eyebrow"></div>
            <div class="theme-mock-heading" aria-hidden="true">
                <span></span>
                <span></span>
            </div>
            <div class="theme-mock-button"></div>
        </div>
        <div class="theme-mock-media"></div>
    </div>

    <div class="theme-mock-products" aria-label="{{ __('Theme product preview') }}">
        @foreach (array_slice($visual['tiles'], 0, 3) as $tile)
            <div class="theme-mock-product">
                <div></div>
                <span title="{{ $tile }}"></span>
            </div>
        @endforeach
    </div>
</div>
