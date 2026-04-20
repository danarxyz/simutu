<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;

class DevSeeder extends Seeder
{
    public function run(): void
    {
        $users = $this->seedUsers();
        $this->seedUnits($users);
        $indicators = $this->seedIndicators();
        $this->seedBooks($indicators);
    }

    private function seedUsers(): array
    {
        $users = [];

        $definitions = [
            'direktur' => [
                'username' => 'direktur',
                'name'     => 'Dr. Hendra Santoso',
                'email'    => 'direktur@simutu.local',
                'phone_number' => '08111000001',
            ],
            'manager_igd' => [
                'username' => 'manager.igd',
                'name'     => 'Ns. Sari Dewi, S.Kep',
                'email'    => 'manager.igd@simutu.local',
                'phone_number' => '08111000002',
            ],
            'manager_ranap' => [
                'username' => 'manager.ranap',
                'name'     => 'Ns. Budi Hartono, S.Kep',
                'email'    => 'manager.ranap@simutu.local',
                'phone_number' => '08111000003',
            ],
            'manager_lab' => [
                'username' => 'manager.lab',
                'name'     => 'Dra. Rina Kusuma, M.Kes',
                'email'    => 'manager.lab@simutu.local',
                'phone_number' => '08111000004',
            ],
            'operator_igd' => [
                'username' => 'operator.igd',
                'name'     => 'Agus Setiawan',
                'email'    => 'operator.igd@simutu.local',
                'phone_number' => '08111000011',
            ],
            'operator_ranap' => [
                'username' => 'operator.ranap',
                'name'     => 'Fitri Handayani',
                'email'    => 'operator.ranap@simutu.local',
                'phone_number' => '08111000012',
            ],
            'operator_lab' => [
                'username' => 'operator.lab',
                'name'     => 'Doni Prasetyo',
                'email'    => 'operator.lab@simutu.local',
                'phone_number' => '08111000013',
            ],
        ];

        $roleMap = [
            'direktur'       => 'direktur',
            'manager_igd'    => 'unit_manager',
            'manager_ranap'  => 'unit_manager',
            'manager_lab'    => 'unit_manager',
            'operator_igd'   => 'unit_operator',
            'operator_ranap' => 'unit_operator',
            'operator_lab'   => 'unit_operator',
        ];

        foreach ($definitions as $key => $data) {
            $user = User::firstOrCreate(
                ['username' => $data['username']],
                array_merge($data, [
                    'password'       => 'password',
                    'auth_provider'  => 'local',
                    'is_active'      => true,
                    'signature_path' => '',
                ])
            );
            $user->syncRoles([$roleMap[$key]]);
            $users[$key] = $user;
        }

        return $users;
    }

    private function seedUnits(array $users): void
    {
        $unitDefs = [
            ['name' => 'Instalasi Gawat Darurat', 'code' => 'IGD',     'is_active' => true,  'pic' => 'manager_igd'],
            ['name' => 'Rawat Inap',               'code' => 'RANAP',   'is_active' => true,  'pic' => 'manager_ranap'],
            ['name' => 'Rawat Jalan',               'code' => 'RAJAL',   'is_active' => true,  'pic' => null],
            ['name' => 'ICU / Intensive Care Unit', 'code' => 'ICU',     'is_active' => true,  'pic' => null],
            ['name' => 'Kamar Operasi',             'code' => 'OK',      'is_active' => true,  'pic' => null],
            ['name' => 'Instalasi Farmasi',         'code' => 'FARMASI', 'is_active' => true,  'pic' => null],
            ['name' => 'Laboratorium Klinik',       'code' => 'LAB',     'is_active' => true,  'pic' => 'manager_lab'],
            ['name' => 'Radiologi',                 'code' => 'RADIO',   'is_active' => false, 'pic' => null],
        ];

        foreach ($unitDefs as $data) {
            $picId = $data['pic'] ? $users[$data['pic']]->id : null;
            Unit::firstOrCreate(
                ['code' => $data['code']],
                ['name' => $data['name'], 'is_active' => $data['is_active'], 'pic_user_id' => $picId]
            );
        }
    }

    private function seedIndicators(): \Illuminate\Support\Collection
    {
        $indicators = [
            [
                'judul_indikator'      => 'Kepatuhan Kebersihan Tangan',
                'layer'                => 'nasional',
                'dimensi_mutu'         => 'keselamatan',
                'jenis_indikator'      => 'proses',
                'satuan_pengukur'      => 'persentase',
                'definisi_operasional' => 'Persentase pelaksanaan hand hygiene yang dilakukan oleh tenaga kesehatan sesuai 5 momen kebersihan tangan WHO.',
                'numerator'            => 'Jumlah tindakan kebersihan tangan yang dilakukan dengan benar',
                'denominator'          => 'Jumlah kesempatan melakukan kebersihan tangan yang seharusnya dilakukan',
                'target_pencapaian'    => 85,
                'target_type'          => 'maximize',
                'periode_pengumpulan_data'       => 'bulanan',
                'periode_analisa_dan_pelaporan'  => 'bulanan',
                'penyajian_data'       => 'run_chart',
                'penanggung_jawab'     => 'Komite PPI',
                'is_active'            => true,
            ],
            [
                'judul_indikator'      => 'Kepatuhan Penggunaan Alat Pelindung Diri (APD)',
                'layer'                => 'nasional',
                'dimensi_mutu'         => 'keselamatan',
                'jenis_indikator'      => 'proses',
                'satuan_pengukur'      => 'persentase',
                'definisi_operasional' => 'Persentase kepatuhan penggunaan APD oleh tenaga kesehatan sesuai indikasi.',
                'numerator'            => 'Jumlah tenaga kesehatan yang menggunakan APD sesuai indikasi',
                'denominator'          => 'Jumlah seluruh tenaga kesehatan yang diamati',
                'target_pencapaian'    => 100,
                'target_type'          => 'maximize',
                'periode_pengumpulan_data'       => 'bulanan',
                'periode_analisa_dan_pelaporan'  => 'bulanan',
                'penyajian_data'       => 'bar_chart',
                'penanggung_jawab'     => 'Komite PPI',
                'is_active'            => true,
            ],
            [
                'judul_indikator'      => 'Kepatuhan Identifikasi Pasien',
                'layer'                => 'nasional',
                'dimensi_mutu'         => 'keselamatan',
                'jenis_indikator'      => 'proses',
                'satuan_pengukur'      => 'persentase',
                'definisi_operasional' => 'Persentase kepatuhan petugas dalam melakukan identifikasi pasien menggunakan minimal 2 identitas sebelum tindakan.',
                'numerator'            => 'Jumlah tindakan identifikasi yang dilakukan dengan benar',
                'denominator'          => 'Jumlah seluruh tindakan yang memerlukan identifikasi pasien',
                'target_pencapaian'    => 100,
                'target_type'          => 'maximize',
                'periode_pengumpulan_data'       => 'bulanan',
                'periode_analisa_dan_pelaporan'  => 'bulanan',
                'penyajian_data'       => 'bar_chart',
                'penanggung_jawab'     => 'Komite PMKP',
                'is_active'            => true,
            ],
            [
                'judul_indikator'      => 'Angka Kejadian Infeksi Daerah Operasi (IDO)',
                'layer'                => 'nasional',
                'dimensi_mutu'         => 'keselamatan',
                'jenis_indikator'      => 'outcome',
                'satuan_pengukur'      => 'persentase',
                'definisi_operasional' => 'Persentase kejadian infeksi pada luka operasi dalam 30 hari pasca operasi bersih.',
                'numerator'            => 'Jumlah kejadian IDO dalam periode pengukuran',
                'denominator'          => 'Jumlah tindakan operasi bersih dalam periode pengukuran',
                'target_pencapaian'    => 2,
                'target_type'          => 'minimize',
                'periode_pengumpulan_data'       => 'bulanan',
                'periode_analisa_dan_pelaporan'  => 'bulanan',
                'penyajian_data'       => 'run_chart',
                'penanggung_jawab'     => 'Komite PPI',
                'is_active'            => true,
            ],
            [
                'judul_indikator'      => 'Waktu Tunggu Rawat Jalan ≤ 60 Menit',
                'layer'                => 'prioritas_rs',
                'dimensi_mutu'         => 'ketepatan_waktu',
                'jenis_indikator'      => 'proses',
                'satuan_pengukur'      => 'persentase',
                'definisi_operasional' => 'Persentase pasien rawat jalan yang mendapatkan pelayanan (bertemu dokter) dalam waktu ≤ 60 menit sejak pendaftaran.',
                'numerator'            => 'Jumlah pasien rawat jalan yang dilayani ≤ 60 menit',
                'denominator'          => 'Jumlah seluruh pasien rawat jalan dalam periode',
                'target_pencapaian'    => 80,
                'target_type'          => 'maximize',
                'periode_pengumpulan_data'       => 'bulanan',
                'periode_analisa_dan_pelaporan'  => 'bulanan',
                'penyajian_data'       => 'run_chart',
                'penanggung_jawab'     => 'Ka. Instalasi Rawat Jalan',
                'is_active'            => true,
            ],
            [
                'judul_indikator'      => 'Kelengkapan Pengisian Resume Medis 24 Jam',
                'layer'                => 'prioritas_rs',
                'dimensi_mutu'         => 'efektivitas',
                'jenis_indikator'      => 'proses',
                'satuan_pengukur'      => 'persentase',
                'definisi_operasional' => 'Persentase rekam medis pasien pulang yang resume medisnya terisi lengkap dalam 24 jam setelah pasien pulang.',
                'numerator'            => 'Jumlah resume medis terisi lengkap dalam 24 jam',
                'denominator'          => 'Jumlah seluruh pasien yang dipulangkan dalam periode',
                'target_pencapaian'    => 100,
                'target_type'          => 'maximize',
                'periode_pengumpulan_data'       => 'bulanan',
                'periode_analisa_dan_pelaporan'  => 'bulanan',
                'penyajian_data'       => 'bar_chart',
                'penanggung_jawab'     => 'Ka. Instalasi Rekam Medis',
                'is_active'            => true,
            ],
            [
                'judul_indikator'      => 'Angka Kejadian Pasien Jatuh',
                'layer'                => 'prioritas_unit',
                'dimensi_mutu'         => 'keselamatan',
                'jenis_indikator'      => 'outcome',
                'satuan_pengukur'      => 'jumlah_kejadian',
                'definisi_operasional' => 'Jumlah kejadian pasien jatuh selama dirawat di rumah sakit yang mengakibatkan cedera maupun tidak.',
                'numerator'            => 'Jumlah kejadian pasien jatuh dalam periode',
                'denominator'          => 'Jumlah hari rawat pasien dalam periode',
                'target_pencapaian'    => 0,
                'target_type'          => 'minimize',
                'periode_pengumpulan_data'       => 'bulanan',
                'periode_analisa_dan_pelaporan'  => 'bulanan',
                'penyajian_data'       => 'run_chart',
                'penanggung_jawab'     => 'Ka. Keperawatan',
                'is_active'            => true,
            ],
            [
                'judul_indikator'      => 'Waktu Tunggu Hasil Laboratorium Cito ≤ 60 Menit',
                'layer'                => 'prioritas_unit',
                'dimensi_mutu'         => 'ketepatan_waktu',
                'jenis_indikator'      => 'proses',
                'satuan_pengukur'      => 'persentase',
                'definisi_operasional' => 'Persentase pemeriksaan laboratorium cito yang hasilnya keluar ≤ 60 menit sejak sampel diterima.',
                'numerator'            => 'Jumlah pemeriksaan cito dengan hasil ≤ 60 menit',
                'denominator'          => 'Jumlah seluruh pemeriksaan laboratorium cito dalam periode',
                'target_pencapaian'    => 80,
                'target_type'          => 'maximize',
                'periode_pengumpulan_data'       => 'bulanan',
                'periode_analisa_dan_pelaporan'  => 'bulanan',
                'penyajian_data'       => 'bar_chart',
                'penanggung_jawab'     => 'Ka. Instalasi Laboratorium',
                'is_active'            => true,
            ],
        ];

        $created = collect();
        foreach ($indicators as $data) {
            $created->push(
                Indicator::firstOrCreate(['judul_indikator' => $data['judul_indikator']], $data)
            );
        }
        return $created;
    }

    private function seedBooks(\Illuminate\Support\Collection $indicators): void
    {
        $book2024 = Book::firstOrCreate(
            ['year' => 2024],
            ['title' => 'Buku Indikator Mutu RS Prima Medika 2024', 'status' => 'archived']
        );

        $book2025 = Book::firstOrCreate(
            ['year' => 2025],
            ['title' => 'Buku Indikator Mutu RS Prima Medika 2025', 'status' => 'active']
        );

        // Semua indikator masuk buku 2025
        foreach ($indicators as $indicator) {
            BookIndicator::firstOrCreate([
                'book_id'      => $book2025->id,
                'indicator_id' => $indicator->id,
            ], ['snapshot_data' => []]);
        }

        // Sebagian indikator di buku 2024
        foreach ($indicators->take(5) as $indicator) {
            BookIndicator::firstOrCreate([
                'book_id'      => $book2024->id,
                'indicator_id' => $indicator->id,
            ], ['snapshot_data' => []]);
        }
    }
}
