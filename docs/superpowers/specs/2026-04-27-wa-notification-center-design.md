# WA Notification Center — Design Spec

**Date:** 2026-04-27  
**Status:** Approved  
**Scope:** Modul notifikasi WhatsApp via Fonnte API untuk admin panel SIMUTU

---

## 1. Arsitektur & Menu

Modul baru di admin panel: **Notifikasi WA**

```
Admin Panel → Notifikasi WA
├── Template Pesan     — CRUD template per event type
├── Aturan Pengiriman  — rule: siapa dapat, kapan, kondisi
└── Riwayat Pengiriman — log setiap kirim + status
```

**Fonnte API token:** disimpan di `.env` sebagai `FONNTE_TOKEN`, diakses via `config('services.fonnte.token')`. Tidak masuk DB.

**Flow pengiriman:**

```
Event terjadi
  → WaNotificationService cek rules aktif untuk event type
    → dispatch SendWaMessageJob per penerima
      → Fonnte API (POST https://api.fonnte.com/send)
        → log hasil ke wa_send_logs
```

Queue via Laravel Horizon yang sudah ada. Tidak ada dependency baru.

---

## 2. Event Types

Developer-defined PHP enum — admin tidak bisa tambah event type baru, hanya aktif/nonaktifkan rule per event.

| Event Type | Trigger |
|------------|---------|
| `grace_period_reminder` | Scheduler harian — cek rules, kalkulasi offset dari deadline |
| `submission_locked` | `LockSubmissionPeriodsJob` setelah lock berhasil |
| `submission_opened` | Observer `SubmissionPeriod` saat `is_open` berubah true |
| `manual_reminder` | Filament Action di halaman MonitoringPengisian |

Scheduler generic — bukan hardcode "kirim H-3", tapi cek semua rules aktif dan kalkulasi apakah hari ini match timing rule masing-masing.

---

## 3. Data Model

### `wa_templates`

| Kolom | Tipe | Keterangan |
|-------|------|-----------|
| `id` | bigint PK | |
| `event_type` | enum | `grace_period_reminder`, `submission_locked`, `submission_opened`, `manual_reminder` |
| `name` | string | Label untuk admin |
| `body` | text | Teks pesan dengan `{{variable}}` placeholders |
| `available_vars` | jsonb | Variabel yang valid untuk event ini |
| `is_active` | boolean | |
| `timestamps` | | |

### `wa_notification_rules`

| Kolom | Tipe | Keterangan |
|-------|------|-----------|
| `id` | bigint PK | |
| `wa_template_id` | FK | → `wa_templates` |
| `recipients` | jsonb | `{type: "role"\|"pic"\|"all_unit_users", roles: [...]}` |
| `timing` | jsonb | `{offset_days: -3, time: "08:00"}` — null = immediate |
| `conditions` | jsonb | `{only_incomplete: true}` — null = always send |
| `is_active` | boolean | |
| `timestamps` | | |

### `wa_send_logs`

| Kolom | Tipe | Keterangan |
|-------|------|-----------|
| `id` | bigint PK | |
| `wa_notification_rule_id` | FK nullable | Null jika manual trigger |
| `unit_id` | FK | → `units` |
| `recipient_phone` | string | |
| `recipient_name` | string | |
| `message_sent` | text | Teks final setelah variable diganti |
| `status` | enum | `pending`, `sent`, `failed` |
| `error_message` | string nullable | |
| `sent_at` | timestamp nullable | |
| `timestamps` | | |

### Variables Tersedia

| Variable | Nilai |
|----------|-------|
| `{{unit_name}}` | Nama unit |
| `{{pic_name}}` | Nama PIC unit |
| `{{deadline}}` | Tanggal akhir grace period |
| `{{month_year}}` | Bulan/tahun periode |
| `{{incomplete_count}}` | Jumlah hari belum diisi |

---

## 4. Komponen Kode

### `app/Enums/WaEventType.php`
```php
enum WaEventType: string {
    case GracePeriodReminder = 'grace_period_reminder';
    case SubmissionLocked    = 'submission_locked';
    case SubmissionOpened    = 'submission_opened';
    case ManualReminder      = 'manual_reminder';
}
```

### `app/Services/WaNotificationService.php`
- Method `dispatch(WaEventType $event, int $unitId, array $context)`
- Cek `config('services.fonnte.token')` — throw jika kosong
- Cari `wa_notification_rules` aktif via join ke `wa_templates.event_type`
- Resolve penerima dari `recipients` jsonb
- Render template — replace `{{variable}}` dengan `$context`
- Idempotency check: skip jika `wa_send_logs` sudah ada `sent` untuk `rule_id + unit_id + today`
- Dispatch `SendWaMessageJob` per penerima

### `app/Jobs/SendWaMessageJob.php`
- `$tries = 3`, exponential backoff
- POST ke Fonnte API
- Update `wa_send_logs.status` → `sent` atau `failed` + `error_message`

### Filament Resources
- `WaTemplateResource` — CRUD + preview rendered message
- `WaNotificationRuleResource` — CRUD, template nonaktif tidak bisa dipilih
- `WaNotificationLogPage` — read-only, filter by status/unit/tanggal, tombol resend per row

---

## 5. Error Handling & Edge Cases

| Kasus | Handling |
|-------|---------|
| Fonnte API gagal | Retry 3x, lalu `status = failed` + log error |
| User tidak punya nomor WA | Skip penerima, log `failed` dengan `"no_phone_number"` |
| Template nonaktif, rule aktif | Service skip rule, tidak dispatch job |
| Duplicate send hari yang sama | Idempotency check di Service sebelum dispatch |
| Unit tidak punya PIC | Skip, log `"no_pic"` |
| Fonnte token kosong | Throw exception, log, tidak dispatch job |

---

## 6. Hal yang Tidak Termasuk Scope

- Admin tidak bisa tambah event type baru via UI (developer-define)
- Tidak ada preview WA langsung dari HP (hanya preview teks di UI)
- Tidak ada scheduling per-unit yang berbeda (semua unit ikut rule yang sama)
- Tidak ada A/B template testing
