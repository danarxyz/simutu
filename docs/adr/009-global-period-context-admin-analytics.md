# ADR-009 — Global Period Context untuk Admin Analytics
**Tanggal:** 2026-03-24
**Status:** Accepted

---

## Konteks

Tim membutuhkan pengalaman lintas-halaman yang konsisten untuk analisis bulanan/historis (Monitoring, Trend, Laporan), namun tetap menjaga Dashboard Admin sebagai panel operasional bulan berjalan.

Saat ini terdapat potensi konflik:
- Kebutuhan UX: period selector sebaiknya konsisten antar halaman analitik
- Ketentuan PRD: Dashboard Admin bersifat fixed bulan berjalan

---

## Opsi yang Dievaluasi

### Opsi A — Global period untuk semua halaman Admin
Semua halaman, termasuk Dashboard Admin, mengikuti periode yang dipilih user.

Kelebihan:
- Konsistensi maksimum
- Perpindahan halaman terasa mulus

Kekurangan:
- Risiko salah baca kondisi operasional harian di dashboard
- Membingungkan saat dashboard dipakai sebagai pusat alert deadline

### Opsi B — Global period hanya untuk area analitik (Monitoring, Trend, Laporan)
Periode disimpan di session dan diterapkan lintas halaman analitik. Dashboard Admin tetap fixed bulan berjalan.

Kelebihan:
- Konsisten untuk kebutuhan analisis historis
- Menjaga fungsi dashboard sebagai panel operasional real-time
- Risiko interpretasi data lebih rendah

Kekurangan:
- Ada dua konteks waktu di area Admin (operasional vs analitik)
- Perlu copy UI yang jelas agar user paham konteks aktif

### Opsi C — Selector terpisah per halaman (tidak global)
Masing-masing halaman punya selector sendiri tanpa sinkronisasi session.

Kelebihan:
- Implementasi relatif sederhana

Kekurangan:
- UX tidak konsisten
- User sering kehilangan konteks periode saat berpindah halaman
- Meningkatkan risiko kesalahan analisis

---

## Keputusan

Memilih **Opsi B**.

- Konteks periode global diterapkan pada **Monitoring, Trend, dan Laporan** (admin analytics area)
- Konteks disimpan di **session**
- **Dashboard Admin tetap fixed bulan berjalan**
- Saat halaman berada di mode historis, UI wajib menampilkan indikator konteks (badge/info bar)

---

## Konsekuensi

### Produk / UX
- Monitoring menyediakan quick switch periode: Bulan Ini, Bulan Lalu, 3 Bulan Terakhir, Custom
- Laporan dan Trend mengikuti periode yang tersimpan di session
- Dashboard Admin tidak ikut override periode historis

### Teknis
- Tambah satu sumber kebenaran konteks periode analitik (service/helper + session key)
- Query layer di Monitoring/Trend/Laporan wajib mengambil periode dari konteks tersebut
- Tambah fallback ke bulan berjalan bila session invalid

### Risiko
- User bisa bingung karena dashboard dan halaman analitik memakai konteks berbeda
- Mitigasi: badge periode aktif + pesan mode historis di halaman analitik

---

## Dokumen yang Diupdate

- docs/prd.md
- docs/architecture/user-flow.md
- docs/adr/README.md
- CLAUDE.md

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-001](001-dashboard-admin-design-decisions.md) | Menjaga dashboard sebagai panel operasional bulan berjalan |
| [ADR-003](003-ux-principles-decisions.md) | Konsistensi konteks lintas halaman + pencegahan salah interpretasi |
| [ADR-004](004-input-data-harian-vs-bulanan.md) | Locking dan monitoring tetap berbasis periode bulanan |
| [ADR-008](008-software-engineering-principles.md) | SSOT untuk konteks periode analitik |
