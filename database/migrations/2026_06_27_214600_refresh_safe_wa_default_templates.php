<?php

use App\Enums\WaEventType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->oldBodies() as $event => $oldBody) {
            $eventType = WaEventType::tryFrom($event);

            if (! $eventType) {
                continue;
            }

            DB::table('wa_templates')
                ->where('event_type', $event)
                ->where('body', $oldBody)
                ->update([
                    'body' => $eventType->exampleBody(),
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        foreach ($this->oldBodies() as $event => $oldBody) {
            DB::table('wa_templates')
                ->where('event_type', $event)
                ->where('body', WaEventType::from($event)->exampleBody())
                ->update([
                    'body' => $oldBody,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function oldBodies(): array
    {
        return [
            'grace_period_reminder' => "Halo {{pic_name}},\n\nData mutu unit *{{unit_name}}* untuk bulan *{{month_year}}* belum lengkap.\n\nBatas waktu: *{{deadline}}*\nHari belum terisi: *{{incomplete_count}} hari*\n\nLengkapi sekarang:\n{{app_url}}",
            'submission_locked' => "Halo {{pic_name}},\n\nPeriode input data mutu *{{month_year}}* untuk unit *{{unit_name}}* telah dikunci.\n\nHubungi admin jika membutuhkan koreksi data.\n\nCek laporan bulan ini:\n{{app_url}}",
            'submission_opened' => "Halo {{pic_name}},\n\nPeriode input data mutu *{{month_year}}* untuk unit *{{unit_name}}* telah dibuka.\n\nInput data sekarang:\n{{app_url}}",
            'period_reopened' => "Halo {{pic_name}},\n\nPeriode input data mutu *{{month_year}}* untuk unit *{{unit_name}}* telah dibuka kembali oleh {{opened_by}}.\n\nAlasan: {{reason}}\n\nSilakan lakukan koreksi data yang diperlukan. Periode akan terkunci otomatis setelah 48 jam.\n\nInput data sekarang:\n{{app_url}}",
            'manual_reminder' => "Halo {{pic_name}},\n\nData mutu unit *{{unit_name}}* bulan *{{month_year}}* belum lengkap.\n\nBatas waktu: *{{deadline}}*\nHari belum terisi: *{{incomplete_count}} hari*\n\nLengkapi sekarang:\n{{app_url}}",
            'admin_data_edited' => "Halo {{pic_name}},\n\nData mutu unit *{{unit_name}}* tanggal *{{date}}* telah diubah admin.\n\nPerubahan:\nN: {{old_n}} → {{new_n}}\nD: {{old_d}} → {{new_d}}\n\nAlasan: {{reason}}\n\nCek riwayat pengisian:\n{{app_url}}",
            'revision_request_submitted' => "📋 *Pengajuan Buka Periode*\n\nDari: *{{requester_name}}*\nUnit: *{{unit_name}}*\nPeriode: *{{month_year}}*\n\nAlasan:\n{{reason}}\n\nTinjau & proses di sini:\n{{admin_url}}",
            'validation_requested' => "📋 *Validasi Pengisian Diajukan*\n\nDari: *{{pengisi_name}}*\nUnit: *{{unit_name}}*\nPeriode: *{{month_year}}*\n\nTinjau dan validasi di sini:\n{{pj_url}}",
            'validation_approved' => "✅ *Pengisian {{month_year}} Valid*\n\nHalo {{pengisi_name}},\n\nPengisian data mutu unit *{{unit_name}}* untuk bulan *{{month_year}}* telah dinyatakan valid oleh penanggung jawab.\n\nLihat laporan:\n{{input_url}}",
            'validation_rejected' => "❌ *Pengisian {{month_year}} Tidak Valid*\n\nHalo {{pengisi_name}},\n\nPengisian data mutu unit *{{unit_name}}* untuk bulan *{{month_year}}* dinyatakan tidak valid.\n\nCatatan:\n{{notes}}\n\nSilakan perbaiki dan ajukan ulang:\n{{input_url}}",
            'pdsa_generated' => "Halo {{pic_name}},\n\nDokumen PDSA baru untuk unit *{{unit_name}}* periode *{{periode}}* sudah tersedia dan perlu segera diisi.\n\nBuka PDSA:\n{{app_url}}",
            'pdsa_submitted' => "📋 *PDSA Menunggu Tinjauan*\n\nUnit: *{{unit_name}}*\nPeriode: *{{periode}}*\nDisubmit oleh: *{{submitter_name}}*\n\nTinjau & beri keputusan:\n{{app_url}}",
            'pdsa_approved' => "Halo {{pic_name}},\n\nDokumen PDSA unit *{{unit_name}}* periode *{{periode}}* telah *DISETUJUI* oleh admin.\n\nLihat PDSA:\n{{app_url}}",
            'pdsa_returned' => "Halo {{pic_name}},\n\nDokumen PDSA unit *{{unit_name}}* periode *{{periode}}* perlu diperbaiki.\n\nCatatan admin:\n{{admin_note}}\n\nPerbaiki sekarang:\n{{app_url}}",
            'atl_generated' => "Halo {{pic_name}},\n\nAda indikator tidak tercapai di unit *{{unit_name}}* periode *{{periode}}*. Dokumen analisa tindak lanjut (ATL) perlu segera diisi.\n\nBuka ATL:\n{{app_url}}",
            'atl_submitted' => "📋 *ATL Menunggu Tinjauan*\n\nUnit: *{{unit_name}}*\nPeriode: *{{periode}}*\nDisubmit oleh: *{{submitter_name}}*\n\nTinjau & beri keputusan:\n{{app_url}}",
            'atl_approved' => "Halo {{pic_name}},\n\nDokumen ATL unit *{{unit_name}}* periode *{{periode}}* telah *DISETUJUI* oleh admin.\n\nLihat ATL:\n{{app_url}}",
            'atl_returned' => "Halo {{pic_name}},\n\nDokumen ATL unit *{{unit_name}}* periode *{{periode}}* perlu diperbaiki.\n\nCatatan admin:\n{{admin_note}}\n\nPerbaiki sekarang:\n{{app_url}}",
            'submission_complete' => "Halo {{pic_name}},\n\nData harian unit *{{unit_name}}* untuk bulan *{{month_year}}* sudah terisi lengkap.\n\nSilakan ajukan validasi jika data sudah final:\n{{app_url}}",
        ];
    }
};
