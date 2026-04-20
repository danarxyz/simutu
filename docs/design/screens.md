# Index Layar Prototipe — SIMUTU
*Referensi Visual untuk Pengembangan UI*

## 1. Dashboard & Monitoring (Admin Panel)
| Screen ID | Nama Layar | Konteks UX |
| :--- | :--- | :--- |
| `4000b081` | Dashboard Admin | Setup checklist & shortcut laporan. |
| `c4e1b905` | Kamus Indikator (List) | Tabel 21 field dengan search/sort. |
| `a52956b7` | Wizard Kamus (Step 1-4) | 21 field dipecah menjadi 4 bagian. |
| `b4a994b9` | Kelola Data Unit | Heatmap pengisian unit (Bulan berjalan). |
| `f539e584` | Laporan RS (Aggregated) | Tabel laporan gabungan seluruh unit. |

---

## 2. Unit RS Operasional (Mobile)
| Screen ID | Nama Layar | Konteks UX |
| :--- | :--- | :--- |
| `4d551cfb` | Dashboard Unit | Hub-and-Spoke, Badge "Belum Isi". |
| `6fee13cc` | Daftar Indikator (To-Do) | List indikator hari ini (Checklist style). |
| `03918cc8` | Form Input (Pembilang/Penyebut) | Bottom sheet/Form input tap-friendly. |
| `52491601` | Form Backfill (Susulan) | Input untuk tanggal yang terlewat. |

---

## 3. Unit RS Manajerial (Desktop)
| Screen ID | Nama Layar | Konteks UX |
| :--- | :--- | :--- |
| `new-unit-dash` | Dashboard Manajer Unit | Sidebar, Tren capaian unit bulan berjalan. |
| `new-unit-rpt` | Laporan Tren Unit | Tabel rincian 12 bulan (Responsive). |
| `new-pdsa-list` | Daftar PDSA | Monitoring indikator yang butuh tindak lanjut. |
| `new-pdsa-form` | Form PDSA (P-D-S-A) | Pengisian narasi perbaikan kualitas. |

---

## 4. Akses Tambahan
- **Login:** `3a9613cc` (Universal Login)
- **Lupa Password:** `4b1d910c` (3-step verification)
- **Audit Log:** `14dac233` (Log aktivitas Admin)
