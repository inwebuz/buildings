@php
    $locales = LaravelLocalization::getSupportedLocales();
    $contacts = config('site');
    // Links to a floor or a filter lead to the same page: search engines are told which address is the main one.
    $canonical ??= url()->current();
    $address = $contacts['address'][app()->getLocale()] ?? null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name'))</title>
    <meta name="description" content="@yield('description', __('site.hero.text'))">
    <meta property="og:title" content="@yield('title', config('app.name'))">
    <meta property="og:description" content="@yield('description', __('site.hero.text'))">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:locale" content="{{ $locales[app()->getLocale()]['regional'] }}">
    <meta name="theme-color" content="#f3f5f3">
    @if ($hidden ?? false)
        <meta name="robots" content="noindex, follow">
    @else
        <link rel="canonical" href="{{ $canonical }}">
    @endif
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @hasSection('image')
        <meta property="og:image" content="@yield('image')">
    @endif
    @foreach ($locales as $code => $properties)
        <link rel="alternate" hreflang="{{ $code }}" href="{{ LaravelLocalization::getLocalizedURL($code, $canonical) }}">
    @endforeach
    <link rel="alternate" hreflang="x-default" href="{{ LaravelLocalization::getLocalizedURL('ru', $canonical) }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('scripts')
</head>
<body class="@yield('body')">
    <a href="#content" class="skip">{{ __('site.nav.skip') }}</a>
    <header class="site-header" data-header>
        <a href="{{ route('home') }}" class="logo">{{ config('app.name') }}</a>
        <nav class="site-nav" aria-label="{{ __('site.nav.menu') }}">
            @include('layouts.nav')
        </nav>
        <nav class="langs" data-langs aria-label="{{ __('site.nav.language') }}">
            @foreach ($locales as $code => $properties)
                <a href="{{ LaravelLocalization::getLocalizedURL($code) }}" hreflang="{{ $code }}" lang="{{ $code }}" aria-label="{{ strtoupper($code) }}, {{ $properties['native'] }}"
                   @if ($code === app()->getLocale()) aria-current="true" @endif>{{ strtoupper($code) }}</a>
            @endforeach
        </nav>
        <details class="menu" data-menu>
            <summary>{{ __('site.nav.menu') }}</summary>
            <nav aria-label="{{ __('site.nav.menu') }}">@include('layouts.nav')</nav>
        </details>
    </header>
    <main id="content">@yield('content')</main>
    <footer class="site-footer">
        <p class="logo">{{ config('app.name') }}</p>
        <nav aria-label="{{ __('site.nav.contacts') }}">@include('layouts.nav')</nav>
        @if ($contacts['phone'] || $contacts['email'] || $address)
            <address>
                @if ($contacts['phone'])
                    <a href="tel:{{ preg_replace('/[^+\d]/', '', $contacts['phone']) }}">{{ $contacts['phone'] }}</a>
                @endif
                @if ($contacts['email'])
                    <a href="mailto:{{ $contacts['email'] }}">{{ $contacts['email'] }}</a>
                @endif
                @if ($address)
                    <span>{{ $address }}</span>
                @endif
            </address>
        @endif
    </footer>
</body>
</html>
