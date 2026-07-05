# RBAC Permission Matrix — SIMUTU
**Rumah Sakit Prima Medika**
Versi: 1.0 | Tanggal: 2026-03-12

---

## Role

| Role | Kode | Deskripsi |
|------|------|-----------|
| Admin / Komite Mutu | `admin` | Akses penuh ke seluruh sistem kecuali input data sebagai unit |
| Petugas Operasional | `unit_operator` | Petugas Unit RS (Mobile): Input Harian, Kalender, Backfill |
| Manajer / Ka. Ruang | `unit_manager` | Manajer Unit RS (Desktop): Laporan, Tren, PDSA, Figura Mutu |
| Direktur / Manajemen | `direktur` | Read-only + export RS secara agregat |

---

## Permission Matrix

### Manajemen Unit

| Aksi | Admin | Operator | Manajer | Direktur |
| :--- | :---: | :---: | :---: | :---: |
| Lihat daftar unit | ✅ | ❌ | ❌ | ❌ |
| Tambah unit | ✅ | ❌ | ❌ | ❌ |
| Edit unit | ✅ | ❌ | ❌ | ❌ |
| Nonaktifkan unit (soft delete) | ✅ | ❌ | ❌ | ❌ |

---

### Manajemen User

| Aksi | Admin | Operator | Manajer | Direktur |
| :--- | :---: | :---: | :---: | :---: |
| Lihat daftar user | ✅ | ❌ | ❌ | ❌ |
| Tambah user | ✅ | ❌ | ❌ | ❌ |
| Edit user | ✅ | ❌ | ❌ | ❌ |
| Assign role | ✅ | ❌ | ❌ | ❌ |
| Hubungkan user ke unit | ✅ | ❌ | ❌ | ❌ |
| Nonaktifkan user | ✅ | ❌ | ❌ | ❌ |
| Reset password user | ✅ | ❌ | ❌ | ❌ |

---

### Kamus Indikator

| Aksi | Admin | Operator | Manajer | Direktur |
| :--- | :---: | :---: | :---: | :---: |
| Lihat daftar indikator | ✅ | ✅ | ✅ | ❌ |
| Lihat detail indikator | ✅ | ✅ | ✅ | ❌ |
| Tambah indikator | ✅ | ❌ | ❌ | ❌ |
| Edit indikator | ✅ | ❌ | ❌ | ❌ |
| Nonaktifkan indikator | ✅ | ❌ | ❌ | ❌ |
| Lihat info penggunaan | ✅ | ❌ | ❌ | ❌ |

---

### Buku Indikator Tahunan

| Aksi | Admin | Operator | Manajer | Direktur |
| :--- | :---: | :---: | :---: | :---: |
| Lihat daftar buku | ✅ | ❌ | ❌ | ❌ |
| Buat buku tahunan | ✅ | ❌ | ❌ | ❌ |
| Pilih indikator ke buku | ✅ | ❌ | ❌ | ❌ |
| Tambah indikator ke buku aktif | ✅ | ❌ | ❌ | ❌ |
| Hapus indikator dari buku | ✅ | ❌ | ❌ | ❌ |

---

### Pemetaan Indikator ke Unit

| Aksi | Admin | Operator | Manajer | Direktur |
| :--- | :---: | :---: | :---: | :---: |
| Lihat pemetaan | ✅ | ❌ | ❌ | ❌ |
| Buat pemetaan | ✅ | ❌ | ❌ | ❌ |
| Hapus pemetaan | ✅ | ❌ | ❌ | ❌ |

---

### Input Data Indikator

| Aksi | Admin | Operator | Manajer | Direktur |
| :--- | :---: | :---: | :---: | :---: |
| Input harian (Pembilang/Penyebut) | ❌ | ✅ | ❌ | ❌ |
| Edit data sebelum deadline | ❌ | ✅ | ❌ | ❌ |
| Input data atas nama unit | ✅ | ❌ | ❌ | ❌ |
| Unlock data terkunci | ✅ | ❌ | ❌ | ❌ |
| Buka periode lampau (backfill) | ✅ | ❌ | ❌ | ❌ |

---

### Dashboard

| Aksi | Admin | Operator | Manajer | Direktur |
| :--- | :---: | :---: | :---: | :---: |
| Dashboard RS (semua unit) | ✅ | ❌ | ❌ | ✅ |
| Dashboard Unit (unit sendiri) | ❌ | ✅ | ✅ | ❌ |
| Ganti periode di dashboard | ✅ | ✅ | ✅ | ✅ |

---

### Analisis & PDSA

| Aksi | Admin | Operator | Manajer | Direktur |
| :--- | :---: | :---: | :---: | :---: |
| Lihat trend unit sendiri | ❌ | ✅ | ✅ | ❌ |
| Lihat trend RS | ✅ | ❌ | ❌ | ✅ |
| Isi Form PDSA | ❌ | ❌ | ✅ | ❌ |
| Monitoring PDSA RS | ✅ | ❌ | ❌ | ❌ |


---

### Laporan

| Aksi | Admin | Unit | Direktur |
|------|-------|------|----------|
| Lihat laporan unit sendiri | ❌ | ✅ | ❌ |
| Lihat laporan semua unit | ✅ | ❌ | ✅ |
| Lihat laporan RS | ✅ | ❌ | ✅ |
| Export PDF laporan unit sendiri | ❌ | ✅ | ❌ |
| Export PDF laporan semua unit | ✅ | ❌ | ✅ |
| Export Excel laporan unit sendiri | ❌ | ✅ | ❌ |
| Export Excel laporan semua unit | ✅ | ❌ | ✅ |

> **Catatan Cetak:** Tidak ada permission "Cetak" terpisah. Fitur cetak menggunakan CSS `@media print` — siapapun yang bisa melihat halaman laporan bisa mencetak via browser (tombol "Cetak" di UI hanya memanggil `window.print()` setelah `@media print` styles aktif). Tidak ada operasi server-side, tidak perlu backend permission.

---


### Figura Mutu

> Figura mutu menampilkan Nama Indikator + Kategori + Target saja (tanpa capaian/keterangan). Sesuai PRD section 11 dan ERD v1.8.
> **'Unit' di tabel ini = `unit_manager` (Manajer/Ka. Ruangan) saja** — Petugas Operasional (`unit_operator`) tidak memerlukan akses figura mutu.

| Aksi | Admin | Manajer Unit | Direktur |
|------|-------|------|----------|
| Lihat figura mutu | ✅ | ✅ (unit sendiri) | ❌ |
| Generate figura mutu | ✅ | ❌ | ❌ |
| Upload / ganti background image | ✅ | ❌ | ❌ |
| Preview fullscreen | ✅ | ✅ (unit sendiri) | ❌ |
| Unduh PDF | ✅ | ✅ (unit sendiri) | ❌ |
| Cetak | ✅ | ✅ (unit sendiri) | ❌ |

> **Background image:** Admin bisa upload gambar latar belakang figura mutu via UI (PRD section 11). Disimpan ke local storage (bukan Cloudflare R2 — dibatalkan, lihat ADR-006), path disimpan di tabel konfigurasi figura. Tidak ada kolom 'keterangan' — figura hanya menampilkan daftar indikator dan target untuk keperluan akreditasi KARS.
> **Catatan Cetak vs Unduh PDF:** 'Unduh PDF' = file download via spatie/laravel-pdf + Gotenberg (queue). 'Cetak' = `window.print()` via browser (client-side, tidak ada backend operation).

---

### Kelola Data Unit

| Aksi | Admin | Unit | Direktur |
|------|-------|------|----------|
| Lihat status pengisian semua unit | ✅ | ❌ | ❌ |
| Kirim reminder WA manual | ✅ | ❌ | ❌ |

---

### Audit Log

| Aksi | Admin | Unit | Direktur |
|------|-------|------|----------|
| Lihat audit log | ✅ | ❌ | ❌ |
| Filter audit log | ✅ | ❌ | ❌ |

---

### Pengaturan Sistem

| Aksi | Admin | Unit | Direktur |
|------|-------|------|----------|
| Akses halaman pengaturan | ✅ | ❌ | ❌ |

---

## Aturan Scope Data

| Role | Scope Data |
|------|-----------|
| Admin | Semua data semua unit |
| Unit | Hanya data unit yang terhubung ke user tersebut |
| Direktur | Semua data semua unit (read-only) |

**Catatan khusus Unit:**
- Jika satu user terhubung ke lebih dari satu unit → bisa akses data semua unit yang terhubung
- Tidak bisa melihat data unit lain yang tidak terhubung dengannya

---

## Implementasi

Menggunakan **Spatie Laravel Permission v6**.

| Komponen | Detail |
|----------|--------|
| Package | `spatie/laravel-permission` |
| Guard | `web` |
| Role | `admin`, `unit_operator`, `unit_manager`, `direktur` |
| Scope unit | Eloquent Global Scope (`UnitScope`) di `IndicatorUnitMapping`, `SubmissionPeriod`, `DailyInput`, `PdsaRecord`, `AtlRecord` — detail implementasi di `app/Models/CLAUDE.md` |
