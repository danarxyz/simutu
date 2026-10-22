<?php

namespace App\Http\Responses;

use App\Services\SdmDirectory;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as Responsable;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class LogoutResponse implements Responsable
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        $sdm = app(SdmDirectory::class);

        // Sesi portal SDM diakhiri sekalian. Tanpa ini pegawai hanya keluar dari
        // SIMUTU: sesi SDM masih hidup, jadi menekan "Masuk dengan akun karyawan"
        // langsung masuk lagi tanpa password. Di komputer unit yang dipakai
        // bergantian, itu berarti logout tidak benar-benar logout.
        //
        // Dirantai untuk semua pengguna, bukan hanya yang tertaut SDM: pada titik
        // ini Filament sudah membatalkan sesi, jadi identitasnya tidak bisa dibaca
        // lagi di sini. SDM aman dipanggil tanpa sesi aktif dan memantulkan balik
        // ke /login, jadi biaya bagi pemakai akun lokal hanya satu lompatan.
        // ponytail: kalau lompatan itu jadi masalah, catat asal login di cookie
        // terpisah lalu rantai hanya untuk akun tertaut.
        if ($sdm->isEnabled()) {
            return redirect()->away($sdm->logoutUrl());
        }

        return redirect('/login');
    }
}
