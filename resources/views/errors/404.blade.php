<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Halaman Tidak Ditemukan: SIMUTU</title>
    @vite(['resources/css/app.css'])
</head>
<body class="font-sans antialiased">
<div class="relative flex min-h-screen items-center justify-center overflow-hidden bg-gray-950">
    <div class="absolute inset-0 bg-gradient-to-br from-amber-600/80 via-gray-950/90 to-gray-950"></div>

    <div class="relative z-10 w-full max-w-md px-6">
        <div class="rounded-2xl border border-white/20 bg-white/95 p-8 shadow-2xl backdrop-blur-md lg:p-10">
            <div class="mb-8 text-center">
                <img src="{{ asset('images/logo-prima.webp') }}" alt="RS Prima Medika" width="192" height="160" class="mx-auto h-20 w-auto">
                <p class="mt-1 text-2xl font-black tracking-tighter text-gray-900">
                    SI<span class="text-amber-600">MUTU</span>
                </p>
            </div>

            <div class="mb-8 space-y-2 text-center">
                <h1 class="text-xl font-bold text-gray-900">Halaman tidak ditemukan</h1>
                <p class="text-sm text-gray-500">Alamat yang Anda tuju tidak tersedia. Periksa tautan atau kembali ke beranda.</p>
            </div>

            <a
                href="{{ url('/') }}"
                class="block w-full rounded-lg bg-amber-600 py-3 text-center text-sm font-bold text-white shadow-md transition hover:bg-amber-500"
            >
                Buka Beranda SIMUTU
            </a>
        </div>
    </div>

    <div class="absolute -mr-20 -mt-20 right-0 top-0 h-96 w-96 rounded-full bg-amber-500/10 blur-3xl"></div>
    <div class="absolute -mb-20 -ml-20 bottom-0 left-0 h-96 w-96 rounded-full bg-amber-500/10 blur-3xl"></div>
</div>
</body>
</html>
