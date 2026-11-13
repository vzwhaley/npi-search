<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Search the public NPI registry by provider, specialty, and location.">
    <title>NPI Registry · Provider search</title>
    {{-- Local CSS needs no Node build; Livewire includes its own Alpine runtime. --}}
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @livewireStyles
</head>
<body>
    <a class="skip-link" href="#main">Skip to search</a>
    <header class="site-header"><div class="header-inner">
        <a class="brand" href="{{ route('providers.search') }}" aria-label="NPI Registry home"><span class="brand-mark" aria-hidden="true">+</span><span>NPI<span class="brand-light"> Registry</span></span></a>
        <span class="header-note"><span class="status-dot" aria-hidden="true"></span> Public provider directory</span>
    </div></header>
    {{ $slot }}
    <footer class="site-footer"><span>Provider information from CMS / NPPES.</span><a href="https://npiregistry.cms.hhs.gov/" target="_blank" rel="noopener noreferrer">Official NPI Registry <span aria-hidden="true">↗</span><span class="sr-only"> (opens in a new tab)</span></a></footer>
    @livewireScripts
</body>
</html>
