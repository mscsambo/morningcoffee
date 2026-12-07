<style>
@foreach ([400 => 'Regular', 700 => 'Bold'] as $weight => $style)
    @php
        $fontPath = 'fonts/Krasar-'.$style;
        $webFont = collect(['woff2', 'woff'])->first(fn ($extension) => is_file(public_path($fontPath.'.'.$extension)));
    @endphp
    @font-face {
        font-family: Krasar;
        font-style: normal;
        font-weight: {{ $weight }};
        font-display: swap;
        src: @if ($webFont) url('/{{ $fontPath }}.{{ $webFont }}') format('{{ $webFont }}'), @endif
             local('Krasar {{ $style }}'), local('Krasar-{{ $style }}');
    }
@endforeach
    :root { --khmer-font: Krasar, "Noto Sans Khmer", "Khmer OS System", sans-serif; }
    :lang(km) { font-family: var(--khmer-font); }
    html:lang(km) { --serif: var(--khmer-font); }
</style>
