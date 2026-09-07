<link rel="manifest" href="{{ asset('manifest.json') }}">
<meta name="theme-color" content="#F3900F">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="SIMUTU">
<link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">

<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('{{ asset('sw.js') }}', { scope: '/' });
        });
    }
</script>
