{{-- Мета-теги страницы из SEO сущности ($seo собирает Services\SeoHead). Подключается в <head> хедера темы. --}}
<title>{{ $seo['title'] }} — {{ $siteName }}</title>
@if($seo['description'])<meta name="description" content="{{ $seo['description'] }}">@endif
<meta name="robots" content="{{ $seo['robots'] }}">
@if($seo['canonical'])<link rel="canonical" href="{{ $seo['canonical'] }}">@endif
<meta property="og:type" content="article">
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:title" content="{{ $seo['og_title'] }}">
@if($seo['og_description'])<meta property="og:description" content="{{ $seo['og_description'] }}">@endif
@if($seo['url'])<meta property="og:url" content="{{ $seo['url'] }}">@endif
@if($seo['og_image'])<meta property="og:image" content="{{ $seo['og_image'] }}">@endif
