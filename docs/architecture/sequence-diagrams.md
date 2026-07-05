# Sequence Diagrams — SIMUTU
Rumah Sakit Prima Medika
Versi: 2.0 | Tanggal: 2026-03-13

> Render diagram di https://mermaid.live atau import ke draw.io

---

## Alur 1 — Input Data Harian oleh Petugas Unit (Mobile)

```mermaid
sequenceDiagram
    actor Staf as Petugas Unit RS
    participant LW as Livewire (Browser)
    participant App as Laravel App
    participant DB as PostgreSQL

    Staf->>LW: Buka halaman input, pilih indikator & tanggal
    LW->>App: Muat daftar indikator unit + status hari ini
    App->>DB: Query indicator_unit_mappings + daily_inputs (tanggal hari ini)
    DB-->>App: Data mapping + status terisi/belum
    App-->>LW: Tampilkan daftar indikator (Pembilang/Penyebut)

    Staf->>LW: Isi Pembilang (N) dan Penyebut (D)
    LW->>LW: Validasi real-time: N > D?

    alt Penyebut = 0 DAN Pembilang > 0
        LW-->>Staf: Error inline — "Penyebut 0 hanya diizinkan jika Pembilang 0"
    else Pembilang > Penyebut
        LW-->>Staf: Error inline — "Pembilang tidak boleh melebihi Penyebut"
        Note over LW: Tombol Simpan disabled, tidak bisa submit
    else Valid (termasuk N=0, D=0)
        LW-->>Staf: Preview capaian hari ini = N/D × 100 (real-time)
        Note over LW: N=0, D=0 -> Capaian "Tidak Ada Pasien"
        Staf->>LW: Klik "Simpan"
        LW->>App: POST daily_inputs {mapping_id, input_date, numerator, denominator, entered_by}
        App->>DB: Cek submission_periods: is_open = true untuk unit + periode ini?

        alt Periode terkunci (is_open = false)
            DB-->>App: is_open = false
            App-->>LW: Error — "Periode ini sudah terkunci. Hubungi Admin."
            LW-->>Staf: Tampilkan banner terkunci + tombol Hubungi Admin WA
        else Periode terbuka
            App->>DB: INSERT/UPDATE daily_inputs (unique: mapping_id + input_date)
            DB-->>App: Berhasil
            App-->>LW: Success response
            LW-->>Staf: Toast sukses + refresh daftar indikator
        end
    end
```

---

## Alur 2 — Admin Input Data Atas Nama Unit

```mermaid
sequenceDiagram
    actor Admin
    participant LW as Livewire (Browser)
    participant App as Laravel App
    participant DB as PostgreSQL
    participant Queue as Redis Queue

    Admin->>LW: Buka halaman monitoring, pilih unit, klik "Input Data"
    LW->>App: Muat daftar indikator unit yang dipilih
    App->>DB: Query indicator_unit_mappings untuk unit tersebut
    DB-->>App: Daftar indikator + status pengisian
    App-->>LW: Tampilkan form input atas nama unit

    Admin->>LW: Isi Numerator, Denominator, pilih tanggal
    Note over LW: Validasi sama dengan Alur 1 (N>D, D=0)
    Admin->>LW: Klik "Simpan"

    LW->>App: POST daily_inputs {mapping_id, input_date, N, D, entered_by: admin.id}
    App->>DB: Cek submission_periods: is_open?

    alt Periode terkunci
        DB-->>App: is_open = false
        App-->>LW: Error — "Periode terkunci"
        LW-->>Admin: Tampilkan error
    else Periode terbuka
        App->>DB: INSERT/UPDATE daily_inputs (entered_by = admin.id)
        DB-->>App: Berhasil
        App->>Queue: Dispatch AuditLog job (low priority) — "Admin input atas nama [Unit]"
        App-->>LW: Success response
        LW-->>Admin: Toast sukses dengan keterangan unit yang dibantu
    end
```

---

## Alur 3 — Auto-lock Periode & Manual Unlock oleh Admin

```mermaid
sequenceDiagram
    participant Scheduler
    participant App as Laravel App
    participant DB as PostgreSQL
    participant Queue as Redis Queue

    Note over Scheduler: Berjalan setiap hari pukul 00:05 WIB

    Scheduler->>App: Trigger AutoLockPeriods command
    App->>DB: Query submission_periods WHERE is_open = true AND bulan sudah H+3
    DB-->>App: Daftar periods yang harus dikunci

    alt Ada periods yang harus dikunci
        loop Untuk setiap period
            App->>DB: UPDATE submission_periods SET is_open=false, locked_at=now()
            DB-->>App: Berhasil
        end
        App->>Queue: Dispatch AuditLog job — "Auto-lock [N] periode"
    else Tidak ada yang perlu dikunci
        Note over App: Tidak ada aksi
    end
```

```mermaid
sequenceDiagram
    actor Admin
    participant LW as Livewire (Browser)
    participant App as Laravel App
    participant DB as PostgreSQL
    participant Queue as Redis Queue

    Note over Admin,LW: Bagian B — Manual Unlock oleh Admin

    Admin->>LW: Buka Monitoring Detail, klik "Buka Periode"
    LW->>LW: Tampilkan confirmation dialog — "Buka periode ini?"
    Admin->>LW: Konfirmasi — "Ya, Buka"
    LW->>App: PATCH submission_periods/{id} {is_open: true}
    App->>DB: UPDATE submission_periods SET is_open=true, opened_at=now(), opened_by=admin.id
    DB-->>App: Berhasil
    App->>Queue: Dispatch AuditLog job (low priority) — "Admin buka periode [Unit] [Bulan]"
    App-->>LW: Success response
    LW-->>Admin: Toast sukses — "Periode berhasil dibuka. Unit bisa mengisi kembali."
```

---

## Alur 4 — Auto-create Submission Period (On-demand)

```mermaid
sequenceDiagram
    actor Staf as Staf Unit
    participant LW as Livewire (Browser)
    participant App as Laravel App
    participant DB as PostgreSQL

    Note over App: Submission period dibuat Scheduler tgl 1 tiap bulan
    Note over App: Tapi jika unit baru ditambah mapping di tengah bulan — dibuat on-demand

    Staf->>LW: Coba input data pertama kali bulan ini
    LW->>App: Cek submission_periods untuk unit + bulan ini
    App->>DB: SELECT submission_periods WHERE unit_id + period

    alt Period belum ada (unit baru dapat mapping)
        DB-->>App: null
        App->>DB: INSERT submission_periods {unit_id, book_id, period_month, period_year, is_open: true}
        DB-->>App: Berhasil — period baru dibuat
        App-->>LW: Period tersedia, lanjut ke input
    else Period sudah ada
        DB-->>App: Data period
        App-->>LW: Gunakan period yang ada
    end
```

---

## Alur 5 — Kirim Reminder WhatsApp Manual oleh Admin

```mermaid
sequenceDiagram
    actor Admin
    participant LW as Livewire (Browser)
    participant App as Laravel App
    participant DB as PostgreSQL
    participant Queue as Redis Queue
    participant Worker as Horizon Worker
    participant Fonnte as Fonnte API

    Admin->>LW: Klik "Kirim Reminder WA" pada unit tertentu di Monitoring
    LW->>LW: Tampilkan confirmation dialog
    Admin->>LW: Konfirmasi — "Ya, Kirim"
    LW->>App: POST send-reminder {unit_id, period}

    App->>DB: Ambil phone_number PIC unit (units.pic_user_id → users.phone_number)
    DB-->>App: Nomor WA PIC

    alt PIC tidak punya nomor WA
        App-->>LW: Error — "PIC unit ini belum memiliki nomor WhatsApp"
        LW-->>Admin: Tampilkan error
    else Nomor tersedia
        App->>Queue: Dispatch SendWhatsAppJob (high priority) {phone, message, unit_id}
        App-->>LW: Response — "Pesan sedang dikirim"
        LW-->>Admin: Toast info — "Reminder sedang diproses"

        Worker->>Queue: Ambil SendWhatsAppJob
        Worker->>Fonnte: POST /send {token, target: phone, message}

        alt Fonnte berhasil
            Fonnte-->>Worker: 200 OK
            Worker->>DB: UPDATE reminder_last_sent_at di submission_periods
            Worker->>Queue: Dispatch AuditLog job — "Reminder WA dikirim ke [Unit]"
            Worker->>LW: Trigger bell notification — "Reminder WA berhasil dikirim ke [Unit]"
        else Fonnte gagal (retry ke-3)
            Fonnte-->>Worker: Error / timeout
            Worker->>Queue: Dispatch AuditLog job — "Reminder WA GAGAL ke [Unit]"
            Worker->>LW: Trigger bell notification — "Reminder WA ke [Unit] gagal — coba lagi"
        end
    end
```

---

## Alur 6 — Notifikasi WhatsApp Otomatis H+3

```mermaid
sequenceDiagram
    participant Scheduler
    participant App as Laravel App
    participant DB as PostgreSQL
    participant Queue as Redis Queue
    participant Worker as Horizon Worker
    participant Fonnte as Fonnte API

    Note over Scheduler: Berjalan setiap hari pukul 08:00 WIB

    Scheduler->>App: Trigger SendAutomaticReminders command
    App->>App: Cek: apakah hari ini H+3 setelah akhir bulan?

    alt Bukan H+3
        Note over App: Tidak ada aksi
    else Hari ini H+3
        App->>DB: Query units yang submission_periods bulan lalu is_open=true (belum lengkap)
        DB-->>App: Daftar unit yang belum lengkap + nomor WA PIC

        loop Untuk setiap unit yang belum lengkap
            App->>Queue: Dispatch SendWhatsAppJob (default priority) {phone, message, unit_id}
        end

        Note over Queue: Job diproses Horizon Worker satu per satu

        loop Untuk setiap job
            Worker->>Queue: Ambil job
            Worker->>Fonnte: POST /send {token, target, message}

            alt Berhasil
                Fonnte-->>Worker: 200 OK
                Worker->>DB: Log hasil ke audit_log
            else Gagal setelah 3x retry
                Fonnte-->>Worker: Error
                Worker->>DB: Catat ke failed_jobs + audit_log
            end
        end
    end
```

---

## Alur 7 — Buat Buku Indikator Tahunan + Snapshot

```mermaid
sequenceDiagram
    actor Admin
    participant LW as Livewire (Browser)
    participant App as Laravel App
    participant DB as PostgreSQL

    Admin->>LW: Buka Buku Tahunan, klik "Buat Buku Baru"
    LW->>LW: Tampilkan step indicator: ① Buat Buku → ② Pilih Indikator → ③ Pemetaan → ④ Selesai

    Admin->>LW: Isi tahun buku, klik "Buat"
    LW->>App: POST books {year, name}
    App->>DB: Cek: ada buku aktif untuk tahun ini?

    alt Sudah ada buku aktif tahun ini
        DB-->>App: Buku ditemukan
        App-->>LW: Error — "Sudah ada buku aktif untuk tahun ini"
        LW-->>Admin: Tampilkan error
    else Belum ada
        App->>DB: INSERT books {year, name, is_active: true}
        DB-->>App: book_id
        App-->>LW: Berhasil, lanjut ke Step 2

        Note over LW: Step 2 — Pilih Indikator dari Kamus
        Admin->>LW: Buka modal pilih indikator (grouped by layer)
        LW->>App: Muat daftar indicators aktif
        App->>DB: SELECT indicators WHERE deleted_at IS NULL
        DB-->>App: Daftar indikator aktif
        App-->>LW: Tampilkan indikator grouped by kategori dengan search

        Admin->>LW: Centang indikator yang dipilih, klik "Tambahkan"
        LW->>App: POST book_indicators {book_id, indicator_ids[]}

        loop Untuk setiap indikator yang dipilih
            App->>DB: SELECT 21 field lengkap dari indicators
            DB-->>App: Data lengkap indikator
            App->>DB: INSERT book_indicators {book_id, indicator_id, snapshot_data: JSON(21 field)}
            Note over App,DB: snapshot_data = salinan JSON semua field saat ini
            DB-->>App: Berhasil
        end

        App-->>LW: Berhasil, lanjut ke Step 3 (Pemetaan)
        LW-->>Admin: Navigasi ke halaman Pemetaan dengan step indicator aktif di Step 3
    end
```

---

## Alur 8 — Export Laporan (via Queue & Local Storage)

```mermaid
sequenceDiagram
    actor User as Admin / Manajer / Direktur
    participant LW as Livewire (Browser)
    participant App as Laravel App
    participant DB as PostgreSQL
    participant Queue as Redis Queue
    participant Worker as Horizon Worker
    participant Storage as Local Storage (storage/app/private/)

    User->>LW: Buka halaman Laporan, atur filter (unit, periode)
    LW->>App: Muat data laporan (auto-load)
    App->>DB: Query daily_inputs + indicator_unit_mappings untuk periode
    DB-->>App: Data laporan
    App-->>LW: Tampilkan tabel laporan compact

    User->>LW: Klik "Export PDF" atau "Export Excel"
    LW->>LW: Tampilkan confirmation summary (Tipe, Unit, Periode)
    User->>LW: Konfirmasi — "Ya, Export"

    LW->>App: POST export {type: pdf/excel, unit_id, period}
    App->>Queue: Dispatch ExportLaporanPdfJob/ExportLaporanExcelJob (queue: exports) {type, filters, user_id}
    App-->>LW: Response — "Export sedang diproses"
    LW-->>User: Toast info — "Laporan sedang diproses. Anda akan diberi tahu saat selesai."
    Note over LW: Tombol kembali normal — user bisa navigasi

    Worker->>Queue: Ambil ExportLaporanJob
    Worker->>DB: Query data laporan lengkap
    DB-->>Worker: Data

    alt Export PDF
        Worker->>Gotenberg: Generate PDF via spatie/laravel-pdf
    else Export Excel
        Worker->>Worker: Generate Excel via Laravel Excel
    end

    alt Export berhasil
        Worker->>Storage: Simpan file ke storage/app/private/
        Storage-->>Worker: success
        Worker->>LW: Trigger bell notification — "Laporan [Unit] [Periode] siap diunduh"
    else Export gagal (setelah 1x retry)
        Worker->>LW: Trigger bell notification — "Export laporan gagal — coba lagi"
    end

    User->>LW: Klik notifikasi [Unduh]
    LW->>App: GET /exports/{id}/download
    App->>App: Cek auth + ownership (ADR-018)
    App->>Storage: Stream file
    Storage-->>User: Download dimulai
```

---

## Alur 9 — Nonaktifkan Indikator (Soft Delete + Undo)

```mermaid
sequenceDiagram
    actor Admin
    participant LW as Livewire (Browser)
    participant App as Laravel App
    participant DB as PostgreSQL
    participant Queue as Redis Queue

    Admin->>LW: Klik "Nonaktifkan" pada indikator di Kamus
    LW->>LW: Tampilkan confirmation dialog — "Nonaktifkan indikator ini?"
    Admin->>LW: Konfirmasi — "Nonaktifkan"

    LW->>App: DELETE indicators/{id} (soft delete)
    App->>DB: Cek: indikator ada di book_indicators buku aktif tahun ini?

    alt Ada di buku aktif
        App->>DB: Cek: ada daily_inputs untuk indikator ini?

        alt Ada data input
            DB-->>App: daily_inputs ditemukan
            App-->>LW: Error — "Indikator tidak bisa dinonaktifkan karena sudah ada data input."
            LW-->>Admin: Tampilkan actionable error
        else Belum ada data input
            DB-->>App: Tidak ada daily_inputs
            App->>DB: UPDATE indicators SET deleted_at = now()
            DB-->>App: Berhasil
            App->>Queue: Dispatch AuditLog job (low priority)
            App-->>LW: Success
            LW-->>Admin: Toast sukses + tombol "Aktifkan Kembali" (5 detik)
        end
    else Tidak ada di buku aktif
        App->>DB: UPDATE indicators SET deleted_at = now()
        DB-->>App: Berhasil
        App->>Queue: Dispatch AuditLog job (low priority)
        App-->>LW: Success
        LW-->>Admin: Toast sukses + tombol "Aktifkan Kembali" (5 detik)
    end

    alt Admin klik "Aktifkan Kembali" dalam 5 detik
        LW->>App: PATCH indicators/{id}/restore
        App->>DB: UPDATE indicators SET deleted_at = null
        DB-->>App: Berhasil
        App-->>LW: Success
        LW-->>Admin: Toast — "Indikator berhasil diaktifkan kembali."
    else 5 detik berlalu tanpa undo
        Note over LW: Toast dismiss, nonaktif bersifat final
    end
```

---

## Alur 10 — PDSA Trigger oleh Scheduler

```mermaid
sequenceDiagram
    participant Scheduler
    participant App as Laravel App
    participant DB as PostgreSQL

    Note over Scheduler: Berjalan tgl 1 tiap bulan pukul 01:00 WIB

    Scheduler->>App: Trigger CheckPdsaTrigger command
    App->>DB: Query indicator_unit_mappings aktif

    loop Untuk tiap mapping
        App->>DB: Query capaian 3 bulan terakhir dalam kuartal (LaporanService)
        DB-->>App: Hasil rata-rata capaian Triwulan

        alt Rata-rata Triwulan "Tidak Tercapai"
            App->>DB: firstOrCreate pdsa_records {mapping_id, trigger_quarter, status: 'pending'}
            DB-->>App: success
        else Rata-rata Triwulan "Tercapai"
            Note over App: Lewati
        end
    end
```

---

## Alur 11 — Daily Backup ke Local Storage

**Update 2026-07-05:** Rencana R2 dibatalkan — lihat ADR-006 (revisi) dan ADR-010 section 11.

```mermaid
sequenceDiagram
    participant Scheduler
    participant App as Laravel App
    participant DB as PostgreSQL
    participant Storage as Local Storage (storage/app/backups/)

    Note over Scheduler: backup:clean 02:30 WIB, backup:run 02:45 WIB

    Scheduler->>App: Trigger backup:run
    App->>DB: pg_dump database
    DB-->>App: simutu_backup.sql.gz (terenkripsi, BACKUP_ARCHIVE_PASSWORD)
    App->>Storage: Simpan ke storage/app/backups/
    Storage-->>App: OK
    App-->>Scheduler: Done (tidak ada notifikasi — cek manual via backup:list)
```
