{{-- Мета-теги страницы ($seo собирает Services\SeoHead): title, description, robots, canonical, hreflang, Open Graph, Twitter, Schema.org. Подключается в <head> хедера темы. --}}
<title>{{ $seo['title'] === $siteName ? $siteName : $seo['title'] . ' — ' . $siteName }}</title>
@if($seo['description'])<meta name="description" content="{{ $seo['description'] }}">@endif
<meta name="robots" content="{{ $seo['robots'] }}">
@if($seo['canonical'])<link rel="canonical" href="{{ $seo['canonical'] }}">@endif
@foreach($seo['alternates'] as $alt)<link rel="alternate" hreflang="{{ $alt['hreflang'] }}" href="{{ $alt['url'] }}">
@endforeach
<meta property="og:type" content="{{ $seo['og_type'] }}">
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:locale" content="{{ $seo['og_locale'] }}">
<meta property="og:title" content="{{ $seo['og_title'] }}">
@if($seo['og_description'])<meta property="og:description" content="{{ $seo['og_description'] }}">@endif
@if($seo['url'])<meta property="og:url" content="{{ $seo['url'] }}">@endif
@if($seo['og_image'])<meta property="og:image" content="{{ $seo['og_image'] }}">@endif
<meta name="twitter:card" content="{{ $seo['og_image'] ? 'summary_large_image' : 'summary' }}">
@if($seo['twitter_site'])<meta name="twitter:site" content="{{ $seo['twitter_site'] }}">@endif
<meta name="twitter:title" content="{{ $seo['og_title'] }}">
@if($seo['og_description'])<meta name="twitter:description" content="{{ $seo['og_description'] }}">@endif
@if($seo['og_image'])<meta name="twitter:image" content="{{ $seo['og_image'] }}">@endif
@if($seo['jsonld'])<script type="application/ld+json">{!! $seo['jsonld'] !!}</script>@endif
