<?php

namespace App\Enums;

enum WaEventType: string
{
    case GracePeriodReminder = 'grace_period_reminder';
    case SubmissionLocked = 'submission_locked';
    case SubmissionOpened = 'submission_opened';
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

    public function label(): string
    {
        return match ($this) {
            self::GracePeriodReminder => 'Pengingat Deadline Pengisian',
            self::SubmissionLocked => 'Periode Dikunci',
            self::SubmissionOpened => 'Periode Dibuka',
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
        };
    }

    public function availableVars(): array
    {
        return match ($this) {
            self::GracePeriodReminder => ['unit_name', 'pic_name', 'deadline', 'month_year', 'incomplete_count'],
            self::SubmissionLocked => ['unit_name', 'pic_name', 'month_year'],
            self::SubmissionOpened => ['unit_name', 'pic_name', 'month_year'],
            self::ManualReminder => ['unit_name', 'pic_name', 'deadline', 'month_year', 'incomplete_count'],
            self::AdminDataEdited => ['unit_name', 'pic_name', 'date', 'old_n', 'old_d', 'new_n', 'new_d', 'reason'],
            self::RevisionRequestSubmitted => ['requester_name', 'unit_name', 'month_year', 'reason', 'admin_url'],
            self::ValidationRequested => ['unit_name', 'pic_name', 'pengisi_name', 'month_year', 'pj_url'],
            self::ValidationApproved => ['unit_name', 'pic_name', 'pengisi_name', 'month_year', 'input_url'],
            self::ValidationRejected => ['unit_name', 'pic_name', 'pengisi_name', 'month_year', 'notes', 'input_url'],
            self::PdsaGenerated, self::PdsaSubmitted, self::PdsaApproved, self::PdsaReturned => ['unit_name', 'pic_name', 'month_year'],
            self::AtlGenerated, self::AtlSubmitted, self::AtlApproved, self::AtlReturned => ['unit_name', 'pic_name', 'month_year'],
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::GracePeriodReminder => 'Dikirim otomatis setiap pagi selama masa tenggang ke unit yang belum melengkapi data bulan lalu.',
            self::SubmissionLocked => 'Dikirim otomatis saat admin mengunci periode input setelah masa tenggang berakhir.',
            self::SubmissionOpened => 'Dikirim otomatis saat admin membuka atau membuka ulang periode input.',
            self::ManualReminder => 'Dikirim manual oleh admin dari halaman Monitoring Pengisian — bisa kapan saja ke unit manapun.',
            self::AdminDataEdited => 'Dikirim otomatis ke penanggung jawab unit saat admin mengubah data harian lewat Mode Lanjutan.',
            self::RevisionRequestSubmitted => 'Dikirim otomatis ke admin saat unit mengajukan permintaan untuk membuka periode yang terkunci.',
            self::ValidationRequested => 'Dikirim ke penanggung jawab unit saat pengisi mengajukan validasi pengisian bulanan.',
            self::ValidationApproved => 'Dikirim ke pengisi data saat penanggung jawab unit menyatakan pengisian valid.',
            self::ValidationRejected => 'Dikirim ke pengisi data saat penanggung jawab unit menyatakan pengisian tidak valid.',
            self::PdsaGenerated, self::PdsaSubmitted, self::PdsaApproved, self::PdsaReturned,
            self::AtlGenerated, self::AtlSubmitted, self::AtlApproved, self::AtlReturned => 'Notifikasi alur PDSA/ATL.',
        };
    }

    public function exampleBody(): string
    {
        return match ($this) {
            self::GracePeriodReminder => "Halo {{pic_name}},\n\nKami mengingatkan bahwa data mutu unit *{{unit_name}}* untuk bulan *{{month_year}}* belum lengkap.\n\nBatas waktu pengisian: *{{deadline}}*\nHari yang belum terisi: *{{incomplete_count}} hari*\n\nMohon segera dilengkapi. Terima kasih 🙏",
            self::SubmissionLocked => "Halo {{pic_name}},\n\nPeriode input data mutu *{{month_year}}* untuk unit *{{unit_name}}* telah dikunci.\n\nHubungi admin jika membutuhkan koreksi data.",
            self::SubmissionOpened => "Halo {{pic_name}},\n\nPeriode input data mutu *{{month_year}}* untuk unit *{{unit_name}}* telah dibuka.\n\nSilakan lengkapi data melalui aplikasi SIMUTU.",
            self::ManualReminder => "Halo {{pic_name}},\n\nIni adalah pengingat untuk melengkapi data mutu unit *{{unit_name}}* bulan *{{month_year}}*.\n\nBatas waktu: *{{deadline}}*\nHari yang belum terisi: *{{incomplete_count}} hari*\n\nTerima kasih 🙏",
            self::AdminDataEdited => "Halo {{pic_name}},\n\nData mutu unit *{{unit_name}}* tanggal *{{date}}* telah diubah oleh admin.\n\nPerubahan:\nN: {{old_n}} → {{new_n}}\nD: {{old_d}} → {{new_d}}\n\nAlasan: {{reason}}\n\nHubungi admin jika ada pertanyaan.",
            self::RevisionRequestSubmitted => "📋 *Pengajuan Buka Periode*\n\nDari: *{{requester_name}}*\nUnit: *{{unit_name}}*\nPeriode: *{{month_year}}*\n\nAlasan:\n{{reason}}\n\nTinjau & proses di sini:\n{{admin_url}}",
            self::ValidationRequested => "📋 *Validasi Pengisian Diajukan*\n\nDari: *{{pengisi_name}}*\nUnit: *{{unit_name}}*\nPeriode: *{{month_year}}*\n\nTinjau dan validasi di sini:\n{{pj_url}}",
            self::ValidationApproved => "✅ *Pengisian {{month_year}} Valid*\n\nHalo {{pengisi_name}},\n\nPengisian data mutu unit *{{unit_name}}* untuk bulan *{{month_year}}* telah dinyatakan valid oleh penanggung jawab.\n\nLihat laporan:\n{{input_url}}",
            self::ValidationRejected => "❌ *Pengisian {{month_year}} Tidak Valid*\n\nHalo {{pengisi_name}},\n\nPengisian data mutu unit *{{unit_name}}* untuk bulan *{{month_year}}* dinyatakan tidak valid.\n\nCatatan:\n{{notes}}\n\nSilakan perbaiki dan ajukan ulang:\n{{input_url}}",
            self::PdsaGenerated, self::PdsaSubmitted, self::PdsaApproved, self::PdsaReturned,
            self::AtlGenerated, self::AtlSubmitted, self::AtlApproved, self::AtlReturned => "Halo {{pic_name}},\n\nTerdapat pembaruan PDSA/ATL untuk unit *{{unit_name}}* periode *{{month_year}}*.",
        };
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
            'requester_name' => ['Nama Pengaju',            'Siti Aminah'],
            'admin_url' => ['Tautan Halaman Admin',    'https://simutu.rs/admin/revision-requests/5/edit'],
            'pengisi_name' => ['Nama Pengisi Data',       'Siti Aminah'],
            'pj_url' => ['Tautan Validasi (PJ)',    'https://simutu.rs/unit/validasi-pengisian?unit_id=3&month=2026-05'],
            'input_url' => ['Tautan Input Harian',     'https://simutu.rs/unit/input-harian?month=2026-05'],
            'notes' => ['Catatan Penolakan',       'Data BOR tidak sesuai laporan unit.'],
        ];

        return collect($this->availableVars())
            ->mapWithKeys(fn ($v) => [$v => $all[$v] ?? [$v, '?']])
            ->all();
    }
}
