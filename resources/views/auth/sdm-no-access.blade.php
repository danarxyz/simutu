@php
    $adminWa = \App\Models\Setting::get(\App\Enums\SettingKey::AdminWaNumber);
    $waDigits = $adminWa ? preg_replace('/\D/', '', $adminWa) : null;
    $rows = array_filter([
        'Nama' => $pending['name'] ?? '',
        'NIP' => $pending['nip'] ?? '',
        'Unit' => $pending['unit'] ?? '',
    ], fn ($value) => filled($value));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Belum Terdaftar di SIMUTU</title>
    @vite(['resources/css/app.css'])
</head>
<body class="font-sans antialiased">
<div class="relative flex min-h-screen items-center justify-center overflow-hidden bg-gray-950">
    <div class="absolute inset-0 bg-gradient-to-br from-amber-600/80 via-gray-950/90 to-gray-950"></div>

    <div class="relative z-10 w-full max-w-md px-6 py-10">
        <div class="rounded-2xl border border-white/20 bg-white/95 p-8 shadow-2xl backdrop-blur-md lg:p-10">
            <div class="mb-8 text-center">
                <img src="{{ asset('images/logo-prima.webp') }}" alt="RS Prima Medika" width="192" height="160" class="mx-auto h-20 w-auto">
                <p class="mt-1 text-2xl font-black tracking-tighter text-gray-900">
                    SI<span class="text-amber-600">MUTU</span>
                </p>
            </div>

            <div class="mb-6 space-y-2 text-center">
                <h1 class="text-xl font-bold text-gray-900">Akun karyawan Anda dikenali</h1>
                <p class="text-sm leading-relaxed text-gray-500">
                    Akun karyawan Anda sudah terverifikasi, tetapi belum ditautkan ke akun SIMUTU.
                    Hanya pegawai yang bertugas mengelola indikator mutu yang diberi akses ke sistem ini.
                </p>
            </div>

            @if ($rows)
                <dl class="mb-6 divide-y divide-gray-100 rounded-lg border border-gray-200 bg-gray-50/80 px-4">
                    @foreach ($rows as $label => $value)
                        <div class="flex items-baseline justify-between gap-4 py-2.5">
                            <dt class="text-sm text-gray-500">{{ $label }}</dt>
                            <dd class="text-sm font-semibold text-gray-900 {{ $label === 'NIP' ? 'tabular-nums' : '' }}">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            <p class="mb-6 text-sm leading-relaxed text-gray-600">
                Butuh akses? Hubungi admin mutu dan sebutkan NIP Anda. Admin akan menautkan data pegawai Anda
                ke akun SIMUTU, setelah itu tombol masuk SSO langsung berfungsi.
            </p>

            <div class="space-y-3">
                @if ($waDigits)
                    <a
                        href="https://wa.me/{{ $waDigits }}"
                        target="_blank"
                        rel="noopener"
                        class="block w-full rounded-lg bg-amber-600 py-3 text-center text-sm font-bold text-white transition hover:bg-amber-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600"
                    >
                        Hubungi admin lewat WhatsApp
                    </a>
                @endif

                <a
                    href="{{ $logoutUrl }}"
                    class="block w-full rounded-lg border border-gray-300 py-3 text-center text-sm font-semibold text-gray-700 transition hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600"
                >
                    Keluar
                </a>
            </div>
        </div>
    </div>

    <div class="absolute right-0 top-0 -mr-20 -mt-20 h-96 w-96 rounded-full bg-amber-500/10 blur-3xl"></div>
    <div class="absolute bottom-0 left-0 -mb-20 -ml-20 h-96 w-96 rounded-full bg-amber-500/10 blur-3xl"></div>
</div>
</body>
</html>
