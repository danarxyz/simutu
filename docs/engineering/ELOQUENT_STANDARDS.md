# 🏛️ Eloquent & Database Standards
**Fokus Utama:** Backend Engineer yang menangani Migrasi & Model.

Dokumen ini adalah standar yang **WAJIB** diikuti saat membuat Model, Migration, Seeder, dan Scheduler.

---

## 🛠️ 1. Aturan Dasar Model
- **Primary Key:** Gunakan `BigInteger` (standard Laravel `id()`).
- **Soft Deletes:** Gunakan trait `use SoftDeletes;` untuk tabel `User`, `Unit`, dan `Indicator`.
- **Mass Assignment:** Gunakan `protected $guarded = [];` di model, namun validasi ketat harus ada di `FormRequest`.

---

## 🧮 2. Accessors & Computed Fields (SSOT)
**DILARANG** menyimpan hasil persentase (%) di database.
- **Implementasi:** Gunakan Laravel Accessor untuk menghitung `result` harian secara *on-the-fly*.
```php
// Model DailyInput
protected function result(): Attribute {
    return Attribute::make(
        get: fn () => ($this->denominator_value > 0)
            ? round($this->numerator_value / $this->denominator_value * 100, 2)
            : null
    );
}
```

---

## 🔍 3. Global Scopes (Multitenancy)
Petugas Unit hanya boleh melihat data unit mereka sendiri.
- Buat `app/Models/Scopes/UnitScope.php`.
- Terapkan ke model: `DailyInput`, `SubmissionPeriod`, `IndicatorUnitMapping`, `PdsaRecord`, `AtlRecord`.
- **Pattern yang Benar:** Scope harus sadar role (*role-aware*) — filter hanya aktif untuk `unit_operator` dan `unit_manager`. Admin dan Direktur otomatis lolos tanpa perlu `->withoutGlobalScope()` manual.

```php
class UnitScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (auth()->check() && auth()->user()->hasAnyRole(['unit_operator', 'unit_manager'])) {
            $unitIds = auth()->user()->units->pluck('id');
            $builder->whereIn('unit_id', $unitIds);
        }
    }
}
```

---

## 🌊 4. Database Observers
Gunakan Observer untuk menangani efek samping (*side effects*).
- **DailyInputObserver:** Setiap kali data input berubah (`saved`/`deleted`) → dispatch `DailyInputChanged` event → `InvalidateLaporanCacheListener` flush cache terkait.
- Jangan taruh `Cache::forget()` di tempat lain — harus terpusat di Listener.

---

## 🔗 5. Integrity (withTrashed)
Audit medis KARS melarang penghapusan total identitas.
- Gunakan `->withTrashed()` pada relasi berikut agar audit trail tetap bisa dibaca meski akun dinonaktifkan:
  - `DailyInput::enteredBy()`
  - `SubmissionPeriod::openedBy()`
  - `Unit::picUser()`

---

## 🔀 6. Pivot Models
- **BookIndicator:** Model `BookIndicator` **WAJIB** `extends Pivot` (bukan `extends Model`). Tabel ini menyimpan `snapshot_data` dan menjadi FK untuk `indicator_unit_mappings`. Pakai `extends Model` → fitur sync dan cascade M2M berperilaku tidak semestinya secara *silent*.

---

## ♻️ 7. Idempotency — Prinsip Wajib

**Definisi:** Operasi yang dijalankan 1x atau 100x menghasilkan state yang sama. Tidak ada duplikasi, tidak ada error jika dijalankan ulang.

**Mengapa kritis untuk SIMUTU:**
- Scheduler jalan tiap hari — bisa crash dan di-restart
- Job queue bisa di-retry karena timeout atau network error
- `docker compose up` dijalankan berulang saat development
- `php artisan migrate` dan `db:seed` harus aman dijalankan ulang

---

### 7a. Idempotency di Seeder

```php
// ❌ SALAH — error jika dijalankan 2x (duplicate key)
Setting::create(['key' => 'grace_period_days', 'value' => '5']);
Role::create(['name' => 'admin']);
User::create(['username' => 'admin', ...]);

// ✅ BENAR — aman dijalankan berkali-kali
Setting::firstOrCreate(
    ['key' => 'grace_period_days'],
    ['value' => '5', 'description' => 'Jumlah hari grace period']
);

Role::firstOrCreate(['name' => 'admin']);

User::firstOrCreate(
    ['username' => 'admin'],
    ['name' => 'Administrator', 'auth_provider' => 'local', ...]
);
```

**Aturan:** Semua Seeder WAJIB pakai `firstOrCreate` atau `updateOrCreate`. Tidak ada `create()` polos untuk data master.

---

### 7b. Idempotency di Scheduler

Scheduler jalan setiap hari — kalau crash dan restart, tidak boleh buat duplikasi.

```php
// ❌ SALAH — bisa buat duplikasi kalau scheduler crash dan re-run
AtlRecord::create([
    'mapping_id' => $mapping->id,
    'period_month' => $bulan,
    'period_year' => $tahun,
    'status' => 'pending',
]);

// ✅ BENAR — idempotent, unique constraint menjaga dari duplikasi
AtlRecord::firstOrCreate(
    [
        'mapping_id'   => $mapping->id,
        'period_month' => $bulan,
        'period_year'  => $tahun,
    ],
    ['status' => 'pending']
);

// ✅ BENAR untuk PDSA
PdsaRecord::firstOrCreate(
    [
        'mapping_id'       => $mapping->id,
        'trigger_quarter'  => $quarter,
        'trigger_year_start' => $tahun,
    ],
    ['status' => 'pending']
);

// ✅ BENAR untuk submission_periods awal bulan
SubmissionPeriod::firstOrCreate(
    [
        'book_id'      => $book->id,
        'unit_id'      => $unit->id,
        'period_month' => $bulan,
        'period_year'  => $tahun,
    ],
    ['is_open' => true, 'opened_at' => now()]
);
```

---

### 7c. Idempotency di Migration

```php
// ❌ SALAH — error jika tabel sudah ada
Schema::create('users', function (Blueprint $table) { ... });
Schema::drop('users');

// ✅ BENAR — aman
Schema::create('users', function (Blueprint $table) { ... }); // sudah wrapped di if (!Schema::hasTable)
Schema::dropIfExists('users');                                // Laravel default di down()

// ✅ BENAR untuk alter column
if (!Schema::hasColumn('users', 'auth_provider')) {
    Schema::table('users', function (Blueprint $table) {
        $table->string('auth_provider')->default('local')->after('password');
    });
}
```

---

### 7d. Idempotency di Queue Job (Race Condition)

Saat `firstOrCreate` dipanggil concurrent dari 2 request bersamaan, bisa terjadi race condition sebelum unique constraint DB menangkap.

```php
// ✅ BENAR — tangani dengan UniqueConstraintViolationException (Laravel 10+)
use Illuminate\Database\UniqueConstraintViolationException;

try {
    $period = SubmissionPeriod::firstOrCreate(
        ['book_id' => $bookId, 'unit_id' => $unitId,
         'period_month' => $month, 'period_year' => $year],
        ['is_open' => true, 'opened_at' => now()]
    );
} catch (UniqueConstraintViolationException) {
    // Race condition — row sudah dibuat request lain, ambil yang ada
    $period = SubmissionPeriod::where([
        'book_id' => $bookId, 'unit_id' => $unitId,
        'period_month' => $month, 'period_year' => $year,
    ])->firstOrFail();
}
```

**Jangan** pakai `catch (\Exception $e)` generic — itu menyembunyikan error lain yang bukan race condition.

---

### 7e. Idempotency di Docker

```yaml
# ✅ BENAR — data persist meski container di-restart atau recreate
services:
  db:
    volumes:
      - postgres_data:/var/lib/postgresql/data  # data tidak hilang
  redis:
    volumes:
      - redis_data:/data

volumes:
  postgres_data:
  redis_data:
```

```bash
# docker compose up bisa dijalankan berkali-kali — aman
# Container yang sudah running tidak di-restart
# Data di volume tidak terhapus

# Yang MENGHAPUS data (jangan di production):
docker compose down -v   # ← flag -v hapus volume → DATA HILANG
docker compose down      # ← tanpa -v, data aman
```

**Aturan:** Di production, **JANGAN PERNAH** jalankan `docker compose down -v`. Hanya `docker compose down` atau `docker compose stop`.

---

### 7f. Idempotency di Export Job

Job export bisa di-retry karena timeout. Pastikan tidak ada file partial yang tersimpan.

```php
// ✅ BENAR — bungkus dalam DB::transaction()
// Jika gagal di tengah → rollback, tidak ada file partial
class ExportLaporanPdfJob implements ShouldQueue
{
    public function handle(): void
    {
        DB::transaction(function () {
            $data = LaporanService::getCapaianBulanan(...);
            $file = Pdf::view('exports.laporan', $data)->toString();
            Storage::disk('r2')->put($this->path, $file);
        });
    }

    // Jika job di-retry, path yang sama akan di-overwrite
    // Tidak ada duplikasi — satu path = satu file
}
```

---

### 7g. Ringkasan Aturan Idempotency

| Konteks | Pattern Wajib |
|---------|---------------|
| Seeder | `firstOrCreate()` — tidak ada `create()` polos |
| Scheduler (ATL/PDSA/Period) | `firstOrCreate()` dengan kolom unique sebagai key |
| Race condition concurrent | `catch (UniqueConstraintViolationException)` |
| Migration alter column | `if (!Schema::hasColumn(...))` |
| Migration drop | `dropIfExists()` |
| Docker volume | Selalu define named volume, jangan `down -v` di production |
| Export Job | `DB::transaction()` — tidak ada partial file |
