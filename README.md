# 🏥 SIMUTU — Sistem Indikator Mutu RS Prima Medika

SIMUTU adalah sistem manajemen, pencatatan, validasi, dan pelaporan indikator mutu terintegrasi untuk **RS Prima Medika**. Dibangun menggunakan teknologi modern berbasis Laravel 13, Filament v5, PostgreSQL, dan Redis untuk memberikan performa tinggi dan keandalan data.

---

## 🛠️ Fitur Utama

- **Kamus Profil Mutu**: Penyusunan dan pengelolaan kamus profil mutu rumah sakit yang dinamis dan terstruktur.
- **Pengisian Harian Terstruktur**: Antarmuka ramah pengguna untuk pengisian numerator & denominator harian dengan validasi otomatis (termasuk penanganan kasus *no-patient*).
- **Validasi Berjenjang & Alur Persetujuan (Validation Workflow)**: Mekanisme peninjauan data bulanan oleh Penanggung Jawab (PJ) Unit sebelum data dikunci untuk laporan.
- **Tanda Tangan Elektronik (TTE) & Antrean TTD**: Pengesahan laporan resmi menggunakan tanda tangan digital/paraf penanggung jawab yang di-overlay langsung ke dokumen PDF.
- **Ekspor Dokumen PDF & Word**: Pembuatan dokumen Kamus Mutu (DOCX) dan Laporan Capaian Bulanan/Tahunan (PDF) secara presisi menggunakan **Gotenberg rendering engine**.
- **Notifikasi WhatsApp Otomatis**: Pengiriman reminder pengisian, notifikasi revisi data, dan pengesahan laporan secara realtime via **Fonnte API Gateway** dengan dukungan manajemen antrean **Laravel Horizon**.

---

## 🚀 Spesifikasi Teknologi (Tech Stack)

- **Backend Framework**: PHP 8.4 + Laravel 13
- **Administration Panel**: Filament v5 (TailwindCSS v4 + Alpine.js + Livewire v4)
- **Database**: PostgreSQL 18 + PGBouncer (Connection Pooling)
- **Caching & Queue**: Redis 8 + Laravel Horizon
- **PDF Rendering**: Gotenberg 8 (via Spatie Laravel PDF)
- **Local Mail Testing**: Mailpit
- **Containerization**: Docker & Docker Compose

---

## 📦 Panduan Instalasi Lokal (Quick Start)

SIMUTU dirancang untuk dapat dijalankan secara instan menggunakan Docker. Pastikan Anda telah memasang **Docker** dan **Docker Compose** di komputer Anda.

### 1. Kloning Repositori
```bash
git clone https://github.com/danarxyz/simutu.git
cd simutu
```

### 2. Salin Konfigurasi Environment
```bash
cp .env.example .env
```
*Konfigurasi default di `.env.example` sudah dioptimalkan untuk langsung terhubung dengan container Docker.*

### 3. Jalankan Container Docker
```bash
docker compose up -d
```
*Perintah ini akan membangun image dan menginstal dependensi Composer/NPM di latar belakang.*

### 4. Setup Aplikasi (Generate Key & Database)
Jalankan perintah berikut untuk menginisialisasi aplikasi Anda:
```bash
# Membuat application key
docker compose exec app php artisan key:generate

# Migrasi tabel database dan seeding data default (Role, Permission, & Akun Admin)
docker compose exec app php artisan migrate --seed
```

---

## 🌐 Akses Layanan Lokal

Setelah container menyala, Anda dapat mengakses layanan berikut di peramban Anda:

| Layanan | URL | Kredensial Bawaan |
| :--- | :--- | :--- |
| **SIMUTU Panel** | [http://localhost:8000/admin](http://localhost:8000/admin) | **Username:** `admin` <br> **Password:** *Sesuai nilai `ADMIN_DEFAULT_PASSWORD` di `.env`* |
| **Laravel Horizon** | [http://localhost:8000/horizon](http://localhost:8000/horizon) | Akses khusus Administrator |
| **Mailpit Console** | [http://localhost:8025](http://localhost:8025) | Tidak memerlukan login |

---

## 📂 Struktur Repositori & Kontribusi

- `/app` — Logika inti aplikasi (Models, Controllers, Livewire, Services).
- `/database` — Migrasi skema database, Factories, dan Seeders.
- `/resources` — Tampilan Blade, komponen Livewire, CSS, dan aset mentah.
- `/routes` — Definisi routing web dan konsol.
- `/tests` — Pengujian otomatis unit & fitur (PHPUnit).

> [!NOTE]  
> Berkas konfigurasi sensitif (`.env`), telemetry agent (`.agents`, `.claude`), berkas penunjang magang (`jurnaluntuklaporanmagang/`), serta berkas cache terabaikan secara permanen oleh `.gitignore` demi menjaga keamanan kode publik.

---

## ⚖️ Lisensi
Aplikasi ini dikembangkan untuk kebutuhan internal **RSU Prima Medika** dan dilindungi hak cipta.
