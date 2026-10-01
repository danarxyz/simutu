<?php

namespace App\Enums;

enum WaEventType: string
{
    case GracePeriodReminder = 'grace_period_reminder';
    case SubmissionLocked = 'submission_locked';
    case SubmissionOpened = 'submission_opened';
    case PeriodReopened = 'period_reopened';
    case ManualReminder = 'manual_reminder';
    case AdminDataEdited = 'admin_data_edited';
    case RevisionRequestSubmitted = 'revision_request_submitted';
    case ValidationRequested = 'validation_requested';
    case ValidationApproved = 'validation_approved';
    case ValidationRejected = 'validation_rejected';
    case PdsaGenerated = 'pdsa_generated';
    case PdsaSubmitted = 'pdsa_submitted';
    case PdsaApproved = 'pdsa_approved';
    case PdsaReturned = 'pdsa_returned';
    case AtlGenerated = 'atl_generated';
    case AtlSubmitted = 'atl_submitted';
    case AtlApproved = 'atl_approved';
    case AtlReturned = 'atl_returned';
    case SubmissionComplete = 'submission_complete';
    case LaporanUnitSiapDisetujui = 'laporan_unit_siap_disetujui';
    case LaporanRsTerbit = 'laporan_rs_terbit';

    public function label(): string
    {
        return match ($this) {
            self::GracePeriodReminder => 'Pengingat Deadline Pengisian',
            self::SubmissionLocked => 'Periode Dikunci',
            self::SubmissionOpened => 'Periode Dibuka',
            self::PeriodReopened => 'Periode Dibuka Kembali',
            self::ManualReminder => 'Pengingat Manual',
            self::AdminDataEdited => 'Data Diubah Admin',
            self::RevisionRequestSubmitted => 'Pengajuan Buka Periode',
            self::ValidationRequested => 'Validasi Pengisian Diajukan',
            self::ValidationApproved => 'Pengisian Dinyatakan Valid',
            self::ValidationRejected => 'Pengisian Dinyatakan Tidak Valid',
            self::PdsaGenerated => 'PDSA Dibuat',
            self::PdsaSubmitted => 'PDSA Diajukan',
            self::PdsaApproved => 'PDSA Disetujui',
            self::PdsaReturned => 'PDSA Dikembalikan',
            self::AtlGenerated => 'ATL Dibuat',
            self::AtlSubmitted => 'ATL Diajukan',
            self::AtlApproved => 'ATL Disetujui',
            self::AtlReturned => 'ATL Dikembalikan',
            self::SubmissionComplete => 'Data Bulan Lengkap',
            self::LaporanUnitSiapDisetujui => 'Laporan Unit Siap Disetujui Atasan',
            self::LaporanRsTerbit => 'Laporan INM/IMP-RS Terbit',
        };
    }

    public function mode(): string
    {
        return match ($this) {
            self::GracePeriodReminder => 'scheduled',
            self::ManualReminder => 'manual',
            default => 'automatic',
        };
    }

    public function availableVars(): array
    {
        return match ($this) {
            self::GracePeriodReminder => ['unit_name', 'pic_name', 'deadline', 'month_year', 'incomplete_count', 'app_url'],
            self::SubmissionLocked => ['unit_name', 'pic_name', 'month_year', 'app_url'],
            self::SubmissionOpened => ['unit_name', 'pic_name', 'month_year', 'app_url'],
            self::PeriodReopened => ['unit_name', 'pic_name', 'month_year', 'reason', 'opened_by', 'app_url'],
            self::ManualReminder => ['unit_name', 'pic_name', 'deadline', 'month_year', 'incomplete_count', 'app_url'],
            self::AdminDataEdited => ['unit_name', 'pic_name', 'date', 'old_n', 'old_d', 'new_n', 'new_d', 'reason', 'app_url'],
            self::RevisionRequestSubmitted => ['requester_name', 'unit_name', 'month_year', 'reason', 'admin_url'],
            self::ValidationRequested => ['unit_name', 'pic_name', 'pengisi_name', 'month_year', 'pj_url'],
            self::ValidationApproved => ['unit_name', 'pic_name', 'pengisi_name', 'month_year', 'input_url'],
            self::ValidationRejected => ['unit_name', 'pic_name', 'pengisi_name', 'month_year', 'notes', 'input_url'],
            self::PdsaGenerated => ['unit_name', 'pic_name', 'periode', 'app_url'],
            self::PdsaSubmitted => ['unit_name', 'submitter_name', 'periode', 'app_url'],
            self::PdsaApproved => ['unit_name', 'pic_name', 'periode', 'app_url'],
            self::PdsaReturned => ['unit_name', 'pic_name', 'periode', 'admin_note', 'app_url'],
            self::AtlGenerated => ['unit_name', 'pic_name', 'periode', 'app_url'],
            self::AtlSubmitted => ['unit_name', 'submitter_name', 'periode', 'app_url'],
            self::AtlApproved => ['unit_name', 'pic_name', 'periode', 'app_url'],
            self::AtlReturned => ['unit_name', 'pic_name', 'periode', 'admin_note', 'app_url'],
            self::SubmissionComplete => ['unit_name', 'pic_name', 'month_year', 'app_url'],
            self::LaporanUnitSiapDisetujui => ['unit_name', 'atasan_name', 'periode', 'app_url'],
            self::LaporanRsTerbit => ['layer_label', 'periode', 'app_url'],
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::GracePeriodReminder => 'Dikirim otomatis setiap pagi selama masa tenggang ke unit yang belum melengkapi data bulan lalu.',
            self::SubmissionLocked => 'Dikirim otomatis saat admin mengunci periode input setelah masa tenggang berakhir.',
            self::SubmissionOpened => 'Dikirim otomatis saat admin membuka atau membuka ulang periode input.',
            self::PeriodReopened => 'Dikirim otomatis saat admin membuka kembali periode terkunci dengan alasan.',
            self::ManualReminder => 'Dikirim manual oleh admin dari halaman Monitoring Pengisian — bisa kapan saja ke unit manapun.',
            self::AdminDataEdited => 'Dikirim otomatis ke penanggung jawab unit saat admin mengubah data harian lewat Mode Lanjutan.',
            self::RevisionRequestSubmitted => 'Dikirim otomatis ke admin saat unit mengajukan permintaan untuk membuka periode yang terkunci.',
            self::ValidationRequested => 'Dikirim ke penanggung jawab unit saat pengisi mengajukan validasi pengisian bulanan.',
            self::ValidationApproved => 'Dikirim ke pengisi data saat penanggung jawab unit menyatakan pengisian valid.',
            self::ValidationRejected => 'Dikirim ke pengisi data saat penanggung jawab unit menyatakan pengisian tidak valid.',
            self::PdsaGenerated => 'Dikirim otomatis ke unit_manager saat PDSA triwulanan baru di-generate — perlu segera diisi.',
            self::PdsaSubmitted => 'Dikirim otomatis ke admin saat unit_manager mengumpulkan dokumen PDSA untuk ditinjau.',
            self::PdsaApproved => 'Dikirim otomatis ke unit_manager saat admin memverifikasi dokumen PDSA.',
            self::PdsaReturned => 'Dikirim otomatis ke unit_manager saat admin mengembalikan PDSA karena perlu diperbaiki.',
            self::AtlGenerated => 'Dikirim otomatis ke unit_manager saat ATL bulanan baru di-generate karena ada indikator tidak tercapai.',
            self::AtlSubmitted => 'Dikirim otomatis ke admin saat unit_manager mengumpulkan dokumen ATL untuk ditinjau.',
            self::AtlApproved => 'Dikirim otomatis ke unit_manager saat admin memverifikasi dokumen ATL.',
            self::AtlReturned => 'Dikirim otomatis ke unit_manager saat admin mengembalikan ATL karena perlu diperbaiki.',
            self::SubmissionComplete => 'Dikirim otomatis ke penanggung jawab unit saat semua hari dalam periode sudah terisi — pengingat satu kali untuk segera ajukan validasi.',
            self::LaporanUnitSiapDisetujui => 'Dikirim otomatis ke Atasan Langsung unit saat Kepala Unit selesai menandatangani laporan mutu bulanan, menandakan giliran persetujuan atasan. Direktur dan Ketua Komite Mutu tidak menerima notifikasi untuk laporan unit biasa.',
            self::LaporanRsTerbit => 'Dikirim otomatis ke Direktur dan Ketua Komite Mutu saat laporan INM atau IMP-RS terbit — wajib ditandatangani langsung oleh mereka, tidak dapat diwakilkan admin.',
        };
    }

    public function exampleBody(): string
    {
        return match ($this) {
            self::GracePeriodReminder => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\ndata mutu unit {{unit_name}} periode {{month_year}} belum lengkap.\n\nHari belum terisi: {{incomplete_count}}\nBatas input: {{deadline}}\n\nMohon dilengkapi melalui SIMUTU:\n{{app_url}}\n\nJika sudah ditindaklanjuti, abaikan pesan ini.",
            self::SubmissionLocked => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\nperiode input {{month_year}} untuk unit {{unit_name}} sudah dikunci.\n\nJika perlu koreksi data, silakan hubungi admin Komite Mutu.\n\nLihat laporan unit:\n{{app_url}}",
            self::SubmissionOpened => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\nperiode input {{month_year}} untuk unit {{unit_name}} sudah dibuka.\n\nSilakan lakukan pengisian melalui SIMUTU:\n{{app_url}}",
            self::PeriodReopened => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\nperiode input {{month_year}} untuk unit {{unit_name}} dibuka kembali oleh {{opened_by}}.\n\nAlasan:\n{{reason}}\n\nPeriode ini akan terkunci otomatis setelah 48 jam.\n\nSilakan cek SIMUTU:\n{{app_url}}",
            self::ManualReminder => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\ndata mutu unit {{unit_name}} periode {{month_year}} belum lengkap.\n\nHari belum terisi: {{incomplete_count}}\nBatas input: {{deadline}}\n\nMohon dilengkapi melalui SIMUTU:\n{{app_url}}\n\nJika sudah ditindaklanjuti, abaikan pesan ini.",
            self::AdminDataEdited => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\ndata mutu unit {{unit_name}} tanggal {{date}} diperbarui oleh admin.\n\nPerubahan:\nN: {{old_n}} ke {{new_n}}\nD: {{old_d}} ke {{new_d}}\n\nAlasan:\n{{reason}}\n\nCek riwayat di SIMUTU:\n{{app_url}}",
            self::RevisionRequestSubmitted => "SIMUTU RS Prima Medika\n\nAdmin Komite Mutu,\nada pengajuan buka periode dari {{requester_name}}.\n\nUnit: {{unit_name}}\nPeriode: {{month_year}}\n\nAlasan:\n{{reason}}\n\nSilakan tinjau di SIMUTU:\n{{admin_url}}",
            self::ValidationRequested => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\n{{pengisi_name}} mengajukan validasi pengisian data mutu.\n\nUnit: {{unit_name}}\nPeriode: {{month_year}}\n\nSilakan tinjau melalui SIMUTU:\n{{pj_url}}",
            self::ValidationApproved => "SIMUTU RS Prima Medika\n\nYth. {{pengisi_name}},\npengisian data mutu unit {{unit_name}} periode {{month_year}} sudah dinyatakan valid.\n\nLihat laporan di SIMUTU:\n{{input_url}}",
            self::ValidationRejected => "SIMUTU RS Prima Medika\n\nYth. {{pengisi_name}},\ndata mutu unit {{unit_name}} periode {{month_year}} perlu diperbaiki.\n\nCatatan:\n{{notes}}\n\nSilakan cek kembali di SIMUTU:\n{{input_url}}",
            self::PdsaGenerated => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\ndokumen PDSA unit {{unit_name}} periode {{periode}} sudah tersedia.\n\nMohon dilengkapi melalui SIMUTU:\n{{app_url}}",
            self::PdsaSubmitted => "SIMUTU RS Prima Medika\n\nAdmin Komite Mutu,\ndokumen PDSA menunggu tinjauan.\n\nUnit: {{unit_name}}\nPeriode: {{periode}}\nPengirim: {{submitter_name}}\n\nSilakan tinjau di SIMUTU:\n{{app_url}}",
            self::PdsaApproved => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\ndokumen PDSA unit {{unit_name}} periode {{periode}} sudah disetujui.\n\nLihat dokumen di SIMUTU:\n{{app_url}}",
            self::PdsaReturned => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\ndokumen PDSA unit {{unit_name}} periode {{periode}} perlu diperbaiki.\n\nCatatan admin:\n{{admin_note}}\n\nSilakan cek di SIMUTU:\n{{app_url}}",
            self::AtlGenerated => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\nada indikator unit {{unit_name}} periode {{periode}} yang belum tercapai.\n\nDokumen ATL sudah tersedia dan perlu dilengkapi.\n\nBuka SIMUTU:\n{{app_url}}",
            self::AtlSubmitted => "SIMUTU RS Prima Medika\n\nAdmin Komite Mutu,\ndokumen ATL menunggu tinjauan.\n\nUnit: {{unit_name}}\nPeriode: {{periode}}\nPengirim: {{submitter_name}}\n\nSilakan tinjau di SIMUTU:\n{{app_url}}",
            self::AtlApproved => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\ndokumen ATL unit {{unit_name}} periode {{periode}} sudah disetujui.\n\nLihat dokumen di SIMUTU:\n{{app_url}}",
            self::AtlReturned => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\ndokumen ATL unit {{unit_name}} periode {{periode}} perlu diperbaiki.\n\nCatatan admin:\n{{admin_note}}\n\nSilakan cek di SIMUTU:\n{{app_url}}",
            self::SubmissionComplete => "SIMUTU RS Prima Medika\n\nYth. {{pic_name}},\ndata harian unit {{unit_name}} periode {{month_year}} sudah terisi lengkap.\n\nJika data sudah final, silakan ajukan validasi melalui SIMUTU:\n{{app_url}}",
            self::LaporanUnitSiapDisetujui => "SIMUTU RS Prima Medika\n\nYth. {{atasan_name}},\nlaporan mutu unit {{unit_name}} periode {{periode}} sudah ditandatangani Kepala Unit dan menunggu persetujuan Anda.\n\nSilakan tinjau di SIMUTU:\n{{app_url}}",
            self::LaporanRsTerbit => "SIMUTU RS Prima Medika\n\nLaporan {{layer_label}} periode {{periode}} sudah terbit dan menunggu tanda tangan Anda.\n\nTanda tangan ini wajib dilakukan langsung, tidak dapat diwakilkan.\n\nSilakan tinjau di SIMUTU:\n{{app_url}}",
        };
    }

    /**
     * Versi ringkas untuk notifikasi aplikasi. Baki notifikasi ponsel memotong teks
     * setelah dua baris, jadi pesan WA yang lengkap dengan salam dan tautan tidak
     * terbaca di sana. Tautannya sendiri tidak perlu ikut: notifikasi sudah membuka
     * halaman yang tepat lewat appPath() saat diketuk.
     */
    public function pushTemplate(): string
    {
        return match ($this) {
            self::GracePeriodReminder,
            self::ManualReminder => 'Data {{unit_name}} periode {{month_year}} belum lengkap. Batas input {{deadline}}.',
            self::SubmissionLocked => 'Periode {{month_year}} untuk {{unit_name}} sudah dikunci.',
            self::SubmissionOpened => 'Periode {{month_year}} untuk {{unit_name}} sudah dibuka.',
            self::PeriodReopened => 'Periode {{month_year}} untuk {{unit_name}} dibuka kembali oleh {{opened_by}}. Terkunci lagi setelah 48 jam.',
            self::AdminDataEdited => 'Data {{unit_name}} tanggal {{date}} diubah admin menjadi N {{new_n}} dari D {{new_d}}.',
            self::RevisionRequestSubmitted => '{{requester_name}} mengajukan buka periode {{month_year}} untuk {{unit_name}}.',
            self::ValidationRequested => '{{pengisi_name}} mengajukan validasi {{unit_name}} periode {{month_year}}.',
            self::ValidationApproved => 'Pengisian {{unit_name}} periode {{month_year}} dinyatakan valid.',
            self::ValidationRejected => 'Pengisian {{unit_name}} periode {{month_year}} perlu diperbaiki.',
            self::PdsaGenerated => 'PDSA {{unit_name}} periode {{periode}} sudah tersedia dan perlu dilengkapi.',
            self::PdsaSubmitted => 'PDSA {{unit_name}} periode {{periode}} dari {{submitter_name}} menunggu tinjauan.',
            self::PdsaApproved => 'PDSA {{unit_name}} periode {{periode}} sudah disetujui.',
            self::PdsaReturned => 'PDSA {{unit_name}} periode {{periode}} dikembalikan untuk diperbaiki.',
            self::AtlGenerated => 'Ada indikator {{unit_name}} periode {{periode}} yang belum tercapai. ATL perlu dilengkapi.',
            self::AtlSubmitted => 'ATL {{unit_name}} periode {{periode}} dari {{submitter_name}} menunggu tinjauan.',
            self::AtlApproved => 'ATL {{unit_name}} periode {{periode}} sudah disetujui.',
            self::AtlReturned => 'ATL {{unit_name}} periode {{periode}} dikembalikan untuk diperbaiki.',
            self::SubmissionComplete => 'Data {{unit_name}} periode {{month_year}} sudah lengkap. Ajukan validasi bila sudah final.',
            self::LaporanUnitSiapDisetujui => 'Laporan {{unit_name}} periode {{periode}} menunggu persetujuan Anda.',
            self::LaporanRsTerbit => 'Laporan {{layer_label}} periode {{periode}} terbit dan menunggu tanda tangan Anda.',
        };
    }

    public function appPath(): string
    {
        return match ($this) {
            self::AdminDataEdited => '/unit/riwayat-harian',
            self::SubmissionLocked => '/unit/laporan-unit',
            self::RevisionRequestSubmitted => '/admin/revision-requests',
            self::PdsaGenerated => '/unit/pdsa-records',
            self::PdsaSubmitted => '/admin/pdsa-records',
            self::PdsaApproved,
            self::PdsaReturned => '/unit/pdsa-records',
            self::AtlGenerated => '/unit/atl-records',
            self::AtlSubmitted => '/admin/atl-records',
            self::AtlApproved,
            self::AtlReturned => '/unit/atl-records',
            self::LaporanUnitSiapDisetujui,
            self::LaporanRsTerbit => '/admin/antrian-ttd',
            default => '/unit/input-harian',
        };
    }

    public function appUrl(): string
    {
        return config('app.url').$this->appPath();
    }

    public function varExamples(): array
    {
        $all = [
            'unit_name' => ['Nama Unit',              'ICU'],
            'pic_name' => ['Nama Penanggung Jawab',    'Budi Santoso'],
            'month_year' => ['Bulan & Tahun',           'April 2026'],
            'deadline' => ['Batas Waktu Input',       '05 Mei 2026'],
            'incomplete_count' => ['Hari Belum Terisi',       '3'],
            'date' => ['Tanggal Data',            '15 April 2026'],
            'old_n' => ['Nilai N Sebelum Diubah',   '5'],
            'old_d' => ['Nilai D Sebelum Diubah',  '10'],
            'new_n' => ['Nilai N Setelah Diubah',  '4'],
            'new_d' => ['Nilai D Setelah Diubah',  '10'],
            'reason' => ['Alasan Perubahan',        'Salah input oleh petugas'],
            'opened_by' => ['Dibuka Oleh',             'Admin Komite Mutu'],
            'requester_name' => ['Nama Pengaju',            'Siti Aminah'],
            'admin_url' => ['Tautan Halaman Admin',    'https://simutu.rs/admin/revision-requests/5/edit'],
            'pengisi_name' => ['Nama Pengisi Data',       'Siti Aminah'],
            'pj_url' => ['Tautan Validasi (PJ)',    'https://simutu.rs/unit/validasi-pengisian?unit_id=3&month=2026-05'],
            'input_url' => ['Tautan Input Harian',     'https://simutu.rs/unit/input-harian?unit_id=3&month=2026-05'],
            'notes' => ['Catatan Penolakan',       'Data BOR tidak sesuai laporan unit.'],
            'periode' => ['Periode',                 'Triwulan 2 2026'],
            'submitter_name' => ['Nama Pengumpul',          'Siti Aminah'],
            'admin_note' => ['Catatan Admin',           'Bagian Plan perlu lebih spesifik.'],
            'atasan_name' => ['Nama Atasan Langsung',   'dr. Bambang'],
            'layer_label' => ['Jenis Laporan',            'INM'],
            'app_url' => ['Tautan',  config('app.url').$this->appPath()],
        ];

        return collect($this->availableVars())
            ->mapWithKeys(fn ($v) => [$v => $all[$v] ?? [$v, '?']])
            ->all();
    }
}
