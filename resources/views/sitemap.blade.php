{{-- The first bracket is apart, otherwise PHP takes the XML header for its own tag. --}}
{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
@php $locales = array_keys(LaravelLocalization::getSupportedLocales()); @endphp
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
@foreach ($pages as $page)
@php $links = array_combine($locales, array_map(fn (string $locale): string => LaravelLocalization::getLocalizedURL($locale, $page['url']), $locales)); @endphp
@foreach ($links as $link)
<url><loc>{{ $link }}</loc>@if ($page['updated'])<lastmod>{{ $page['updated']->toAtomString() }}</lastmod>@endif

@foreach ($links as $locale => $alternate)
<xhtml:link rel="alternate" hreflang="{{ $locale }}" href="{{ $alternate }}"/>
@endforeach
</url>
@endforeach
@endforeach
</urlset>
