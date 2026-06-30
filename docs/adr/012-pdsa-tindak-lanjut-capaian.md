
# ADR-012 — PDSA: Tindak Lanjut Capaian Tidak Tercapai
**Tanggal:** 2026-04-08 (Diperbarui: 2026-04-14)
**Status:** Accepted

---

## Konteks

Review pembimbing dan user (Super Admin, 14 April 2026) meminta penyederhanaan dan kejelasan terkait deteksi kegagalan indikator yang mewajibkan pengisian form tindak lanjut PDSA (Plan-Do-Study-Act). PDSA adalah siklus peningkatan mutu standar akreditasi KARS.

Daripada menggunakan logika "3 bulan berturut-turut", disepakati bahwa sistem menggunakan pendekatan **Matriks Waktu Triwulanan**.

---

## Keputusan

Sistem mengevaluasi **Capaian Agregat (Rata-rata)** pada setiap akhir Triwulan (Q1, Q2, Q3, Q4). Jika nilai rata-rata Triwulan tersebut **Tidak Tercapai**, sistem akan men-trigger form Tugas PDSA Triwulan yang harus diisi oleh Staf Unit. 

Evaluasi tingkat Semester atau Tahunan tidak men-trigger PDSA baru, melainkan hanya berfungsi untuk merangkum hasil PDSA dari tiap Triwulan.

---

## Detail Keputusan

### Siapa yang Mengisi
**Staf Unit** — karena mereka yang bertanggung jawab atas pelaksanaan indikator di unitnya. Admin bisa memonitor status semua PDSA dari Dashboard Admin dan halaman Tindak Lanjut Unit.

### Sifat (Blocking vs Non-Blocking)
**Non-blocking** — unit tetap bisa menginput data harian tanpa harus mengisi PDSA terlebih dahulu. PDSA muncul sebagai tugas di grup sidebar "Ruang Kerja Mutu". Alasan: memblokir input data akan menghambat operasional harian unit.

### Definisi "Triwulanan"
Berbasis kuartal kalender standar:
- **Q1:** Jan–Mar (Dievaluasi awal April)
- **Q2:** Apr–Jun (Dievaluasi awal Juli)
- **Q3:** Jul–Sep (Dievaluasi awal Oktober)
- **Q4:** Okt–Des (Dievaluasi awal Januari tahun berikutnya)

Contoh: 
Jan = 100%, Feb = 100%, Mar = 50%. Rata-rata Q1 = 83% (Target 85%).
Maka pada awal April, sistem akan men-trigger tugas **PDSA Q1** untuk unit tersebut karena rata-rata kuartalnya Tidak Tercapai.

---

## Schema

Tabel baru: `pdsa_records`

```
mapping_id                → FK ke indicator_unit_mappings
trigger_quarter           → 1, 2, 3, atau 4 (Q1-Q4)
trigger_year              → tahun (misal: 2026)
plan                      → P: rencana perbaikan
do_description            → D: pelaksanaan
study                     → S: analisis
action_taken              → A: tindakan/standar baru
status                    → pending | submitted
submitted_by              → FK ke users
submitted_at              → timestamp pengisian

UNIQUE (mapping_id, trigger_quarter, trigger_year)
```

---

## Logika Deteksi (PdsaService)

Dijalankan oleh Scheduler setiap tanggal 1 pada bulan April, Juli, Oktober, dan Januari:

```php
// Pseudocode (Dijalankan misal pada 1 April untuk Q1):
foreach (semua mapping aktif) {
    $rataRataTriwulan = LaporanService::getAgregatTriwulan($mapping, $quarterLalu, $tahunLalu);
    
    if ($rataRataTriwulan < Target) { // Tidak Tercapai
        PdsaRecord::firstOrCreate([
            'mapping_id' => $mapping->id,
            'trigger_quarter' => $quarterLalu,
            'trigger_year' => $tahunLalu,
        ], ['status' => 'pending']);
    }
}
```

---

## Tampilan UI

| Halaman | Komponen | Trigger |
|---------|---------|---------|
| Ruang Kerja Mutu (Unit) | Daftar Tugas PDSA | Ada `pdsa_records` status `pending` untuk unit ini |
| Laporan Unit | Kolom/Lampiran PDSA | Laporan yang di-export akan melampirkan PDSA terkait |
| Tindak Lanjut Unit (Admin)| Bank PDSA | Semua PDSA di RS yang masuk antrean |

---

## Alternatif yang Ditolak

**PDSA blocking** — ditolak karena menghambat input harian unit. Prioritas KARS adalah data terisi, bukan form tindak lanjut yang mungkin terlambat karena teknis sistem.

**3 bulan berturut-turut (Berurutan / Rolling)** — Awalnya direncanakan, namun ditolak di fase final karena sulit dikomunikasikan dan divalidasi oleh User/KARS. Evaluasi berbasis "Kuartal/Triwulan" (Q1, Q2, Q3, Q4) jauh lebih familiar secara manajerial di Rumah Sakit.

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-008](008-software-engineering-principles.md) | SSOT `LaporanService` — deteksi status memanggil service yang sama |
