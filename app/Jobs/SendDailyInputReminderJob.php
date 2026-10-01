<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SettingKey;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\MappingUnitScope;
use App\Models\Scopes\UnitScope;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Services\WebPushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Pengingat input harian lewat Web Push.
 *
 * Dijalankan dua kali sehari. Putaran kedua hanya menyapa unit yang masih kosong,
 * dan memakai tag notifikasi yang sama supaya menimpa pengingat pertama alih-alih
 * menumpuk dua baris untuk hari yang sama.
 */
#[Tries(1)]
#[FailOnTimeout]
class SendDailyInputReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public function __construct(public string $round = 'pertama')
    {
        $this->onQueue('scheduled');
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['scheduler', 'push', 'daily-input-reminder', $this->round];
    }

    public function handle(WebPushService $push): void
    {
        if (! $push->isConfigured() || ! Setting::get(SettingKey::PushReminderEnabled)) {
            return;
        }

        $today = today();

        // Satu putaran hanya boleh mengirim sekali per hari. Penanda ini habis
        // tengah malam, jadi hari berikutnya tidak terhalang. Ditulis sebelum
        // pengiriman: kalau job mati di tengah jalan, lebih baik sebagian unit
        // terlewat daripada sebagian lain ditagih dua kali.
        $marker = "push:daily-reminder:{$this->round}:{$today->toDateString()}";

        if (! Cache::add($marker, true, now()->endOfDay())) {
            return;
        }

        $this->dispatchReminders($push, $today);
    }

    private function dispatchReminders(WebPushService $push, Carbon $today): void
    {
        $openUnitIds = SubmissionPeriod::query()
            ->withoutGlobalScope(UnitScope::class)
            ->effectivelyOpen()
            ->where('period_year', $today->year)
            ->where('period_month', $today->month)
            ->pluck('unit_id')
            ->unique();

        if ($openUnitIds->isEmpty()) {
            return;
        }

        // Pemilihan indikator harus sama persis dengan layar Input Harian
        // (DailyInputResource): buku aktif, mapping aktif, tanpa menyaring
        // periode_pengumpulan_data.
        //
        // Kolom itu menggambarkan periode ANALISA, bukan ritme pengisian. Hampir
        // seluruh indikator tercatat 'bulanan' padahal Input Harian tetap memintanya
        // setiap hari, jadi menyaring 'harian' di sini membuat pengingat tidak pernah
        // terkirim untuk indikator apa pun.
        $mappings = IndicatorUnitMapping::query()
            ->withoutGlobalScope(UnitScope::class)
            ->where('is_active', true)
            ->whereIn('unit_id', $openUnitIds)
            ->whereHas('bookIndicator.book', fn ($b) => $b->where('status', 'active'))
            ->get(['id', 'unit_id']);

        if ($mappings->isEmpty()) {
            return;
        }

        $filledMappingIds = DailyInput::query()
            ->withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $mappings->pluck('id'))
            ->whereDate('input_date', $today)
            ->pluck('mapping_id')
            ->flip();

        $units = Unit::query()
            ->whereIn('id', $mappings->pluck('unit_id')->unique())
            ->where('is_active', true)
            ->with('users')
            ->get()
            ->keyBy('id');

        foreach ($mappings->groupBy('unit_id') as $unitId => $unitMappings) {
            $unit = $units->get($unitId);

            if (! $unit) {
                continue;
            }

            $total = $unitMappings->count();
            $missing = $unitMappings->reject(fn ($m) => $filledMappingIds->has($m->id))->count();

            if ($missing === 0) {
                continue;
            }

            $userIds = $unit->users->pluck('id')->all();

            if ($userIds === []) {
                continue;
            }

            $push->sendToUsers($userIds, [
                'title' => $this->title(),
                'body' => $this->body($unit->name, $missing, $total),
                // Tag per unit per hari: pengingat kedua menimpa yang pertama.
                'tag' => "input-harian-{$unitId}-{$today->toDateString()}",
                'url' => '/unit/input-harian',
                'action_label' => 'Isi sekarang',
            ], ttl: $this->ttlSeconds());
        }
    }

    private function title(): string
    {
        return $this->round === 'kedua'
            ? 'Terakhir untuk hari ini'
            : 'Input harian belum lengkap';
    }

    private function body(string $unitName, int $missing, int $total): string
    {
        if ($missing === $total) {
            return $this->round === 'kedua'
                ? "Belum ada input untuk {$unitName} hari ini. Isi sebelum ganti hari."
                : "Belum ada input untuk {$unitName} hari ini.";
        }

        return $this->round === 'kedua'
            ? "{$missing} indikator {$unitName} masih kosong. Isi sebelum ganti hari."
            : "{$missing} dari {$total} indikator {$unitName} belum diisi hari ini.";
    }

    /**
     * Pengingat yang lewat hari sudah tidak berguna. Batasi umurnya supaya HP yang
     * mati semalam tidak membanjirkan notifikasi basi begitu dinyalakan.
     */
    private function ttlSeconds(): int
    {
        return max(600, (int) now()->endOfDay()->diffInSeconds(now(), absolute: true));
    }
}
