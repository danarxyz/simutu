# ADR-019 — Notification Bell Strategy
**Tanggal:** 2026-05-01
**Status:** Accepted

---

## Konteks

Sistem notifikasi SIMUTU sebelumnya tidak konsisten:
- Bell (`sendToDatabase`) hanya dipakai di 3 export jobs
- Semua event workflow penting (ATL, PDSA, lock periode, pemetaan) hanya pakai toast yang hilang begitu user navigasi
- Background jobs tidak punya notifikasi error sama sekali
- Link di bell notif export mengarah ke direct download (route lama) bukan Export History

Akibatnya: admin tidak tahu ada PDSA/ATL baru masuk, unit_manager tidak tahu PDSA-nya di-return, periode dikunci tanpa bell ke user.

---

## Keputusan

### Prinsip Utama

**Bell = event yang terjadi di luar sesi aktif user, dan user perlu tahu untuk ambil tindakan atau tidak ketinggalan.**

Test tiga pertanyaan:
1. Apakah user sedang online saat event terjadi? → Tidak = bell wajib
2. Apakah user perlu ambil tindakan setelah tahu? → Ya = bell
3. Apakah terlewat = masalah? → Ya = bell wajib

**Background job = selalu bell.** User tidak online saat job selesai. Toast tidak berguna.

---

### Inventaris Bell Notifications

#### Background Jobs

| Job | Event | Bell ke |
|-----|-------|---------|
| `GenerateAtlRecordsJob` | ATL baru di-generate | unit_manager per unit yang terdampak |
| `GeneratePdsaRecordsJob` | PDSA baru di-generate | unit_manager per unit yang terdampak |
| `LockSubmissionPeriodsJob` | Periode dikunci otomatis | unit_operator + unit_manager per unit |
| `ExportLaporanExcelJob` | Export selesai | User yang trigger export |
| `ExportLaporanPdfJob` | Export selesai | User yang trigger export |
| `ExportPdsaPdfJob` | Export selesai | User yang trigger export |
| `SignExportJob` *(baru)* | TTD kedua selesai | unit_manager pemilik export |
| Semua job | Job gagal (`failed()`) | User yang trigger / admin |

#### Workflow ATL

| Event | Actor | Bell ke |
|-------|-------|---------|
| ATL di-generate otomatis | System | unit_manager unit terdampak |
| Unit submit ATL | unit_manager | Semua admin |
| Admin approve ATL | Admin | unit_manager pemilik ATL |
| Admin return ATL | Admin | unit_manager pemilik ATL |

#### Workflow PDSA

| Event | Actor | Bell ke |
|-------|-------|---------|
| PDSA di-generate otomatis | System | unit_manager unit terdampak |
| Unit submit PDSA | unit_manager | Semua admin |
| Admin approve PDSA | Admin | unit_manager pemilik PDSA |
| Admin return PDSA | Admin | unit_manager pemilik PDSA |

#### Workflow Export & TTD (ADR-018)

| Event | Actor | Bell ke |
|-------|-------|---------|
| Export ready | Job | User yang trigger |
| Export gagal | Job | User yang trigger |
| TTD pertama selesai | unit_manager | Semua admin → link ke Antrian TTD |
| TTD kedua selesai | Admin | unit_manager → link ke Export History |

#### Workflow Lock/Unlock Periode

| Event | Actor | Bell ke |
|-------|-------|---------|
| Periode dikunci otomatis | `LockSubmissionPeriodsJob` | unit_operator + unit_manager per unit |
| Admin kunci periode manual | Admin | unit_operator + unit_manager per unit |
| Admin buka periode manual | Admin | unit_operator + unit_manager per unit |

#### Workflow Pemetaan Indikator

| Event | Actor | Bell ke |
|-------|-------|---------|
| Indikator baru dipetakan ke unit | Admin | unit_manager unit terdampak |

---

### Yang Cukup Toast (tidak perlu bell)

| Event | Alasan |
|-------|--------|
| Data harian berhasil disimpan | User online, tidak ada follow-up action |
| Buku diaktifkan/diarsipkan | Admin yang eksekusi, sudah tahu hasilnya |
| Pemetaan dihapus | Admin yang eksekusi, sudah tahu hasilnya |
| Validasi error (N>D, periode terkunci, dll) | User online, inline feedback cukup |
| Reminder WA dikirim manual | Admin yang eksekusi, sudah tahu hasilnya |
| Export job di-trigger | User online saat klik — toast + link ke Export History |

---

### Struktur Bell Notification

Setiap bell notification wajib punya:
- **Title** — singkat, jelas event apa
- **Body** — konteks: unit mana, periode apa, indikator apa
- **Action button** — link ke halaman yang relevan (bukan direct download)

Contoh format:

```php
Notification::make()
    ->title('PDSA Baru Menunggu Review')
    ->body('Unit ICU — Triwulan 1 2026 — Indikator Kepatuhan Cuci Tangan')
    ->actions([
        NotificationAction::make('lihat')
            ->label('Buka PDSA')
            ->url(route('filament.admin.resources.pdsa-records.index'))
    ])
    ->sendToDatabase($adminUsers);
```

---

### Link di Bell Notification

| Event | Link tujuan |
|-------|------------|
| Export ready/failed | `/admin/export-history` atau `/unit/export-history` |
| TTD pertama selesai | `/admin/antrian-ttd` |
| TTD kedua selesai | `/unit/export-history` |
| PDSA submit | `/admin/resources/pdsa-records` |
| PDSA returned/approved | `/unit/resources/pdsa-records/{id}` |
| ATL submit | `/admin/resources/atl-records` |
| ATL returned/approved | `/unit/resources/atl-records/{id}` |
| Periode dikunci/dibuka | `/unit/laporan-unit` |
| Indikator dipetakan | `/unit/resources/atl-records` (atau dashboard) |

---

## Konsekuensi

### Positif
- Tidak ada event penting yang terlewat karena user tidak online
- Admin selalu tahu ada PDSA/ATL baru masuk tanpa harus cek manual
- unit_manager tahu status review tanpa harus polling halaman
- Audit trail notif tersimpan di database (Filament `notifications` table)

### Negatif / Tradeoff
- Bell notif bisa jadi noise kalau terlalu banyak — perlu judul dan body yang informatif agar user tidak dismiss semua
- `GenerateAtlRecordsJob` dan `GeneratePdsaRecordsJob` perlu kirim notif per unit — bisa banyak notif sekaligus kalau banyak unit tidak tercapai. Acceptable karena event ini hanya terjadi sekali per bulan/triwulan.

---

## Komponen yang Perlu Diubah

| Komponen | Perubahan |
|----------|-----------|
| `GenerateAtlRecordsJob` | Tambah bell notification per unit_manager |
| `GeneratePdsaRecordsJob` | Tambah bell notification per unit_manager |
| `LockSubmissionPeriodsJob` | Tambah bell notification (sudah ada WA, tambah bell) |
| `ExportLaporanExcelJob` | Fix link → Export History, tambah `failed()` |
| `ExportLaporanPdfJob` | Fix link → Export History, tambah `failed()` |
| `ExportPdsaPdfJob` | Fix link → Export History, tambah `failed()` |
| `SignExportJob` *(baru)* | Bell ke unit_manager saat TTD kedua selesai |
| `ViewAtlRecord` (admin) | Bell ke unit_manager saat review |
| `ViewPdsaRecord` (admin) | Bell ke unit_manager saat review |
| `EditPdsaRecord` (unit) | Bell ke admin saat submit |
| `AtlRecordResource` (unit) | Bell ke admin saat submit |
| `MonitoringPengisian` | Bell ke unit saat admin buka/kunci periode manual |
| `IndicatorMappingsRelationManager` | Bell ke unit_manager saat indikator dipetakan |

---

## Addendum 2026-07-13: Lifecycle Notifikasi (Read State & Retensi)

**Konteks.** ADR ini semula hanya mengatur *pembuatan* notifikasi (judul, isi, tombol aksi) dan diam soal apa yang terjadi *setelah* notifikasi dibaca. Akibatnya implementasi patuh pada ADR tapi tetap salah dari sisi pengguna: seorang staf mengklik tombol "Input Data" di lonceng, mengerjakan tugasnya, tapi notifikasinya tidak pernah hilang. Lonceng terus menumpuk dan kehilangan makna sebagai penanda "ada yang perlu dikerjakan".

**Akar masalah.** Filament hanya menandai notifikasi database sebagai terbaca kalau aksinya menyatakan `->markAsRead()`. Seluruh aksi di codebase memakai `->url(...)` polos, yang menavigasi tapi tidak mengubah read state.

### Keputusan

1. **Setiap tombol aksi pada notifikasi database WAJIB memanggil `->markAsRead()`.**
   `->url(...)` dan `->markAsRead()` bisa dirangkai: Filament merender elemen sebagai `<a href>` sekaligus memasang handler Alpine `markAsRead()`.

   ```php
   NotificationAction::make('input')
       ->label('Input Data')
       ->url($inputUrl)
       ->markAsRead(),
   ```

   Aturan ini dijaga otomatis oleh `tests/Feature/Notifications/NotificationMarkAsReadTest.php::test_semua_aksi_notifikasi_database_menandai_terbaca`, yang memindai `app/` dan gagal kalau ada aksi `sendToDatabase` baru yang lupa `markAsRead()`.

2. **Retensi 90 hari, hanya untuk notifikasi yang sudah dibaca.**
   Jadwal lama `model:prune --model=DatabaseNotification` **tidak pernah melakukan apa pun**: `Illuminate\Notifications\DatabaseNotification` tidak memakai trait `Prunable`, jadi `model:prune` melewatinya dan tabel `notifications` tumbuh tanpa batas. Diganti dengan `app:prune-notifications --days=90` (mingguan, `withoutOverlapping`).

   Notifikasi yang **belum dibaca tidak pernah dihapus berapa pun umurnya**: notifikasi belum terbaca masih merupakan tugas terbuka bagi seseorang, dan menghapusnya diam-diam berarti menghilangkan pekerjaan.

### Yang belum diputuskan

Auto-dismiss berbasis penyelesaian tugas (menandai notifikasi terbaca ketika tugasnya selesai lewat jalur lain, misalnya user masuk lewat deep link WhatsApp dan bukan lewat lonceng) belum diimplementasikan. Ini butuh penanda korelasi (`data.tag`) di payload notifikasi. Sampai itu ada, notifikasi tugas yang diselesaikan tanpa menyentuh lonceng tetap tertinggal sebagai belum terbaca.
