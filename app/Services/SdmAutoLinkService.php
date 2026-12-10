<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

/**
 * Menautkan otomatis akun SIMUTU ke pegawai Sistem SDM saat NIP keduanya
 * sama persis, supaya superadmin tidak menautkan satu per satu lewat form
 * pengguna ketika banyak akun lama sudah punya pasangannya di SDM.
 *
 * NIP dipakai sebagai kunci pencocokan, bukan nama: nama bisa beda ejaan atau
 * gelar antara dua sistem, sedangkan NIP adalah pengenal resmi kepegawaian.
 * Pencarian SDM sendiri bersifat fuzzy (nama, NIP, atau username), jadi
 * hasilnya selalu disaring ulang dengan kecocokan NIP persis di sini.
 */
class SdmAutoLinkService
{
    public function __construct(
        private readonly SdmDirectory $sdm,
        private readonly SdmProfileMapper $mapper,
    ) {}

    /**
     * Pratinjau pencocokan tanpa menyimpan apa pun.
     *
     * @return array{
     *     enabled: bool,
     *     matched: list<array{name: string, nip: string, employee_label: string}>,
     *     ambiguous: list<array{name: string, nip: string, count: int}>,
     *     taken: list<array{name: string, nip: string}>,
     *     not_found: list<array{name: string, nip: string}>,
     * }
     */
    public function preview(): array
    {
        return $this->run(apply: false);
    }

    /**
     * Jalankan pencocokan dan simpan setiap kecocokan tunggal yang ditemukan.
     * Hanya `sdm_user_id` dan `auth_provider` yang diubah; field lain tidak
     * disentuh, sama seperti penautan manual lewat form pengguna.
     *
     * @return array{matched: int, ambiguous: int, taken: int, not_found: int}
     */
    public function apply(): array
    {
        $result = $this->run(apply: true);

        return [
            'matched' => count($result['matched']),
            'ambiguous' => count($result['ambiguous']),
            'taken' => count($result['taken']),
            'not_found' => count($result['not_found']),
        ];
    }

    /**
     * @return array{enabled: bool, matched: array<int, array<string, mixed>>, ambiguous: array<int, array<string, mixed>>, taken: array<int, array<string, mixed>>, not_found: array<int, array<string, mixed>>}
     */
    private function run(bool $apply): array
    {
        if (! $this->sdm->isEnabled()) {
            return ['enabled' => false, 'matched' => [], 'ambiguous' => [], 'taken' => [], 'not_found' => []];
        }

        $matched = [];
        $ambiguous = [];
        $taken = [];
        $notFound = [];

        // Hanya akun yang belum tertaut dan punya NIP: yang sudah tertaut
        // tidak perlu dicocokkan lagi, dan yang tidak punya NIP tidak punya
        // apa pun untuk dicocokkan.
        $candidates = User::whereNull('sdm_user_id')
            ->whereNotNull('nip')
            ->orderBy('name')
            ->get();

        foreach ($candidates as $user) {
            // Dibaca ulang tiap iterasi: tautan yang baru disimpan di loop ini
            // sendiri harus ikut dianggap terpakai pada kandidat berikutnya.
            $takenIds = $this->mapper->takenSdmUserIds();

            $matches = collect($this->sdm->search($user->nip))
                ->filter(fn (array $employee): bool => $this->mapper->nip($employee) === $user->nip)
                ->values();

            if ($matches->isEmpty()) {
                $notFound[] = ['name' => $user->name, 'nip' => $user->nip];

                continue;
            }

            if ($matches->count() > 1) {
                // Dua pegawai SDM dengan NIP sama adalah kesalahan data di
                // sumbernya; lebih aman diserahkan ke admin daripada ditebak.
                $ambiguous[] = ['name' => $user->name, 'nip' => $user->nip, 'count' => $matches->count()];

                continue;
            }

            $employee = $matches->first();
            $employeeId = (int) ($employee['id'] ?? 0);

            if ($employeeId < 1 || in_array($employeeId, $takenIds, true)) {
                $taken[] = ['name' => $user->name, 'nip' => $user->nip];

                continue;
            }

            if ($apply) {
                $user->forceFill([
                    'sdm_user_id' => $employeeId,
                    'auth_provider' => 'sdm',
                ])->save();
            }

            $matched[] = [
                'name' => $user->name,
                'nip' => $user->nip,
                'employee_label' => $this->mapper->label($employee),
            ];
        }

        return ['enabled' => true, 'matched' => $matched, 'ambiguous' => $ambiguous, 'taken' => $taken, 'not_found' => $notFound];
    }
}
