@props([
    'label' => null,
])

@php
    static $cachedInnerSvg = null;
    static $cachedViewBox = '0 0 158.8601106844401 161.67789999999997';

    if ($cachedInnerSvg === null) {
        $svgPath = public_path('assets/svg/logo-masjid.svg');
        $rawSvg = is_file($svgPath) ? (string) file_get_contents($svgPath) : '';

        if ($rawSvg !== '') {
            if (preg_match('/viewBox="([^"]+)"/i', $rawSvg, $viewBoxMatch) === 1) {
                $cachedViewBox = $viewBoxMatch[1];
            }

            $inner = (string) preg_replace('/^.*?<svg\b[^>]*>/is', '', $rawSvg, 1);
            $inner = (string) preg_replace('/<\/svg>\s*$/is', '', $inner, 1);
            $inner = (string) preg_replace('/<title\b[^>]*>.*?<\/title>/is', '', $inner);
            $inner = (string) preg_replace('/\sid="[^"]*"/i', '', $inner);
            $inner = (string) preg_replace('/\sfill="(?!none\b)[^"]*"/i', ' fill="currentColor"', $inner);

            $cachedInnerSvg = trim($inner);
        } else {
            $cachedInnerSvg = '';
        }
    }
@endphp

<svg
    xmlns="http://www.w3.org/2000/svg"
    viewBox="{{ $cachedViewBox }}"
    fill="currentColor"
    @if ($label)
        role="img"
        aria-label="{{ $label }}"
    @else
        aria-hidden="true"
    @endif
    focusable="false"
    {{ $attributes }}
>{!! $cachedInnerSvg !!}</svg>
