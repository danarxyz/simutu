# 📋 Task Allocation: Niko & Diah
**Project:** SIMUTU Laravel Development

Gunakan pembagian ini sebagai panduan awal untuk membagi tugas backend agar tidak saling tumpang tindih (*code collision*).

---

## 🧔 Niko (Core Engine & Database)
**Tanggung Jawab Utama:** Membangun fondasi data dan logika inti.

1.  **DB Schema & Migrations:** Membuat seluruh tabel sesuai `docs/erd/erd.md`.
2.  **Eloquent Models:** Menerapkan standar di `ELOQUENT_STANDARDS.md` (Soft deletes, Scopes).
3.  **LaporanService:** Implementasi SSOT perhitungan capaian (Rumus N=0, D=0).
4.  **Auth & RBAC:** Implementasi Spatie Permission (Role: admin, unit_operator, unit_manager, direktur — sesuai rbac.md).
5.  **Infrastructure:** Setup Docker, Redis, dan local file storage (Cloudflare R2 dibatalkan — lihat ADR-006).

---

## 👩 Diah (Interface & Reporting)
**Tanggung Jawab Utama:** Membangun alur kerja pengguna dan sistem output.

1.  **Filament Resources:** Membangun CRUD untuk Unit, User, Kamus Indikator (Wizard 4 langkah), dan Buku Tahunan.
2.  **Monitoring System:** Membangun halaman kelola data unit (Heatmap/Accordion).
3.  **Reporting Engine:** Implementasi Export PDF (Gotenberg) dan Excel (Laravel Excel).
4.  **PDSA Trigger:** Implementasi sistem deteksi otomatis rata-rata capaian Triwulan (Q1-Q4) Tidak Tercapai (sesuai ADR-012).
5.  **WhatsApp Integration:** Integrasi Fonnte API untuk reminder otomatis/manual.

---

## 🤝 Kolaborasi
- **Daily Sync:** Update progress setiap pagi via channel koordinasi.
- **Code Review:** Niko me-review logic Diah, Diah me-review UI/UX Niko.
- **API/Service Contract:** Disepakati di awal sebelum mulai koding fitur yang saling berkaitan.

