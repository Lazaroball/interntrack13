<link rel="manifest" href="/manifest.webmanifest">
<link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
<meta name="theme-color" content="#ffffff">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="InternTrack">
@auth
    @if (auth()->user()->role === 'student')
        <meta name="it-csrf" content="{{ csrf_token() }}">
        <meta name="it-user" content="{{ auth()->id() }}">
        <meta name="it-server-time" content="{{ now()->toIso8601String() }}">
        <script src="{{ asset('js/offline-queue.js') }}?v={{ @filemtime(public_path('js/offline-queue.js')) }}" defer></script>
    @endif
@endauth