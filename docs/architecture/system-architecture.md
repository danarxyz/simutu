# System Architecture Diagram — SIMUTU
Rumah Sakit Prima Medika
Versi: 2.0 | Tanggal: 2026-04-12

---

## 1. Arsitektur Keseluruhan

```mermaid
graph TB
    subgraph Client["🌐 Client"]
        BrowserMobile["Smartphone\n(Petugas Unit RS)"]
        BrowserDesktop["Desktop / PC\n(Admin / Manajer Unit / Direktur)"]
    end

    subgraph Docker["🐳 Docker Network (Internal)"]
        Nginx["Nginx\n:80 / :443\n(Reverse Proxy + Security Headers)"]
        App["PHP-FPM / Laravel App\n:9000\n(Argon2id, RBAC, Filament)"]
        PostgreSQL["PostgreSQL 16\n:5432\n(Database Utama - No Host Binding)"]
        Redis["Redis 7.x\n:6379\n(Cache + Queue)"]
        Horizon["Laravel Horizon\n(Queue Worker)"]
        Scheduler["Laravel Scheduler\n(Cron Jobs)"]
    end

    subgraph Storage["💾 Local Storage (storage/app/)"]
        Local_Export["private/ (File Export PDF/Excel)"]
        Local_Backup["backups/ (Daily DB Backups)"]
    end

    subgraph External["☁️ External Services"]
        Fonnte["Fonnte API\napi.fonnte.com\n(WhatsApp Gateway)"]
    end

    BrowserMobile -->|"HTTPS (Auth-gated download endpoint)"| Nginx
    BrowserDesktop -->|"HTTPS"| Nginx
    Nginx -->|"FastCGI"| App
    App -->|"Query / Write"| PostgreSQL
    App -->|"Cache R/W\nQueue Push"| Redis
    Redis -->|"Job Dispatch"| Horizon
    Horizon -->|"HTTP POST"| Fonnte
    Horizon -->|"Write (Backup/Export)"| Local_Backup
    App -->|"Stream via /exports/{id}/download"| Local_Export
    Scheduler -->|"Trigger Commands"| App

    style PostgreSQL fill:#dcfce7,stroke:#16a34a
    style External fill:#f0f9ff,stroke:#0891b2
    style Storage fill:#fff7ed,stroke:#ea580c
```

---

## 2. Security Baseline (ADR-010)

1. **Password Hashing:** Menggunakan **Argon2id** (bukan bcrypt).
2. **Database:** PostgreSQL hanya accessible dalam Docker network (tidak ada port binding ke host di production).
3. **Storage:** Local storage (`storage/app/private/`) — bukan lagi Cloudflare R2 (dibatalkan, lihat ADR-006 revisi 2026-06-10). Akses file export hanya via endpoint auth-gated `/exports/{id}/download` (cek ownership), bukan URL statis.
4. **App User:** Container berjalan sebagai **non-root user**.
5. **Nginx:** Dilengkapi security headers (CSP, HSTS, X-Frame-Options).

---

## 3. Web Request Flow (Cache-First)

```mermaid
flowchart LR
    Browser -->|"1. HTTPS Request"| Nginx
    Nginx -->|"2. FastCGI"| App

    App -->|"3. Cek cache"| Redis
    Redis -->|"4a. Cache HIT\nReturn data"| App
    App -.->|"4b. Cache MISS\nQuery DB"| PostgreSQL
    PostgreSQL -.->|"5. Data"| App
    App -.->|"6. Simpan ke cache\nTTL sesuai jenis data"| Redis

    App -->|"7. Response"| Nginx
    Nginx -->|"8. Response"| Browser
```

**Cache TTL:**
| Data | TTL |
|------|-----|
| KPI Dashboard Admin | 1 jam |
| Grafik Trend RS | 1 jam |
| Daftar indikator/unit aktif | 24 jam |
| Status monitoring harian | 30 menit |
| Capaian Unit (Mobile) | 15 menit |

---

## 4. Background Job & Storage Flow

```mermaid
flowchart TD
    subgraph Triggers["Triggers"]
        ExportClick["Admin/Manajer klik\n'Export'"]
        SchedulerBackup["Daily Backup\n02:00 WIB"]
        SchedulerPDSA["Check PDSA Trigger\nSetiap tgl 1"]
    end

    subgraph Queue["Redis Queue"]
        QWa["Queue: wa\n(WA manual + otomatis)"]
        QScheduled["Queue: scheduled\n(Generate/Lock jobs)"]
        QExports["Queue: exports\n(Export PDF/Excel)"]
        QDefault["Queue: default\n(sisanya)"]
    end

    subgraph Worker["Horizon Worker"]
        WA["SendWaMessageJob"]
        Backup["backup:run (Scheduler, bukan queue job)"]
        Export["ExportLaporanPdfJob / ExportLaporanExcelJob"]
    end

    subgraph Dest["Local Storage"]
        Local_B["storage/app/backups/"]
        Local_E["storage/app/private/"]
    end

    Backup -->|"Write"| Local_B
    Export -->|"Write"| Local_E
```

**Catatan 2026-07-05:** Diagram di atas diupdate — nama queue sesuai `config/horizon.php` saat ini (`default`/`exports`/`scheduled`/`wa`, lihat ADR-021 Q3/Q6), dan destinasi backup/export sudah local storage (bukan R2, lihat ADR-006).


    AdminClick -->|"Dispatch"| QHigh
    SchedulerAuto -->|"Dispatch per unit"| QDefault
    ExportClick -->|"Dispatch"| QLow
    AuditEvent -->|"Dispatch"| QLow

    QHigh --> WA
    QDefault --> WA
    QLow --> Export
    QLow --> Audit

    WA -->|"HTTP POST"| Fonnte["Fonnte API"]
    Export -->|"Generate file"| Storage["File Storage"]
    Audit -->|"Write"| PostgreSQL["PostgreSQL\naudit_log"]

    WA -->|"Sukses/Gagal"| Bell["Bell Notification\n(Livewire event)"]
    Export -->|"File ready"| Bell
```

---

## 4. Scheduled Tasks

```mermaid
flowchart LR
    subgraph Cron["Scheduler Container — Asia/Jakarta"]
        T1["00:05 WIB\nAutoLockPeriods"]
        T2["08:00 WIB\nSendAutomaticReminders"]
        T3["03:00 WIB\nClearExpiredCache"]
        T4["01-tgl setiap bulan\nAutoCreateSubmissionPeriods"]
    end

    T1 -->|"Set is_open=false\nwhere H+5 exceeded"| PG["PostgreSQL\nsubmission_periods"]
    T2 -->|"Dispatch job\nper unit belum isi"| Redis["Redis Queue"]
    T3 -->|"Flush expired keys"| RedisCache["Redis Cache"]
    T4 -->|"INSERT submission_periods\nuntuk semua unit aktif"| PG
```

---

## 5. Environment Separation

| Service | Local Dev | Staging | Production |
|---------|-----------|---------|------------|
| Nginx | ✅ | ✅ | ✅ |
| PHP-FPM / Laravel | ✅ | ✅ | ✅ |
| PostgreSQL 16 | ✅ | ✅ | ✅ |
| Redis 7.x | ✅ | ✅ | ✅ |
| Laravel Horizon | ✅ | ✅ | ✅ |
| Laravel Scheduler | ✅ | ✅ | ✅ |
| Mailpit | ✅ | ❌ | ❌ |
| Fonnte API | ❌ Mock | ✅ Real | ✅ Real |
| APP_DEBUG | `true` | `true` | `false` |
| Log Level | `debug` | `info` | `error` |

---

## 6. GitFlow & CI/CD Pipeline

```mermaid
gitGraph
    commit id: "Initial"
    branch develop
    checkout develop
    commit id: "Feature A"
    commit id: "Feature B"
    branch feature/input-data
    checkout feature/input-data
    commit id: "Implement"
    checkout develop
    merge feature/input-data id: "Merge feature"
    commit id: "Deploy staging (auto)"
    checkout main
    merge develop id: "Manual approval gate"
    commit id: "Deploy production"
```

**Pipeline:**
- Push ke `feature/*` → run tests
- Merge ke `develop` → auto deploy ke **staging**
- Merge `develop` → `main` → manual approval gate → deploy **production**

