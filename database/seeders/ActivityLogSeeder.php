<?php

namespace Database\Seeders;

use App\Models\Export;
use App\Models\Indicator;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Spatie\Activitylog\Models\Activity;

/**
 * Entri audit log lintas channel (model / auth / system) agar AuditLogResource
 * tampil berisi. Channel taxonomy mengikuti ADR Audit Log.
 *
 * Idempotent: dilewati bila sudah ada entri channel 'auth' (penanda seeder ini).
 */
class ActivityLogSeeder extends Seeder
{
    public function run(): void
    {
        if (Activity::whereJsonContains('properties->demo_seed', true)->exists()) {
            return;
        }

        $admin     = User::where('username', 'admin')->first();
        $manajemen = User::where('username', 'manajemen')->first();
        $managers  = User::whereIn('username', ['manager.igd', 'manager.ranap', 'manager.lab'])->get();
        $operators = User::whereIn('username', ['operator.igd', 'operator.ranap', 'operator.lab'])->get();

        if (! $admin) {
            return;
        }

        $allUsers = collect([$admin, $manajemen])->filter()->merge($managers)->merge($operators);

        // ── auth: login tersebar 30 hari terakhir ───────────────────
        foreach ($allUsers as $user) {
            for ($i = 0; $i < random_int(2, 5); $i++) {
                $this->log('auth', 'login', $user, $user, [
                    'subject_label' => $user->name,
                    'ip'            => '10.10.' . random_int(0, 5) . '.' . random_int(2, 254),
                ], Carbon::now()->subDays(random_int(0, 30))->setTime(random_int(7, 9), random_int(0, 59)));
            }
        }
        $this->log('auth', 'logout', $admin, $admin, ['subject_label' => $admin->name],
            Carbon::now()->subDays(1)->setTime(17, 5));

        // ── model: CRUD master data ─────────────────────────────────
        foreach (Indicator::limit(4)->get() as $indicator) {
            $this->log('model', 'created', $admin, $indicator, [
                'subject_label' => $indicator->judul_indikator,
            ], Carbon::now()->subDays(random_int(40, 90)));
            $this->log('model', 'updated', $admin, $indicator, [
                'subject_label' => $indicator->judul_indikator,
                'attributes'    => ['target_pencapaian' => $indicator->target_pencapaian],
            ], Carbon::now()->subDays(random_int(10, 39)));
        }

        foreach (Unit::limit(3)->get() as $unit) {
            $this->log('model', 'created', $admin, $unit, [
                'subject_label' => $unit->name,
            ], Carbon::now()->subDays(random_int(60, 90)));
        }

        foreach (Export::whereJsonContains('filters->demo', true)->limit(5)->get() as $export) {
            $causer = $export->user ?? $admin;
            $this->log('export', 'created', $causer, $export, [
                'subject_label' => $export->getPeriodeLabel(),
                'export_type'   => $export->type,
            ], $export->created_at ?? now());
        }

        // ── system: job terjadwal ───────────────────────────────────
        $systemEvents = [
            ['Penguncian periode submission H+5 selesai', 'lock_submission_periods'],
            ['Pembuatan ATL otomatis untuk indikator tidak tercapai', 'generate_atl_records'],
            ['Pembersihan export kadaluarsa', 'cleanup_expired_exports'],
            ['Pengecekan jadwal notifikasi WA harian', 'check_wa_schedule'],
        ];
        foreach ($systemEvents as [$label, $event]) {
            $this->log('system', $event, null, null, [
                'subject_label' => $label,
            ], Carbon::now()->subDays(random_int(1, 14))->setTime(0, 5));
        }
    }

    private function log(string $channel, string $description, ?User $causer, $subject, array $properties, Carbon $at): void
    {
        $properties['demo_seed'] = true;
        $logger = activity($channel)->withProperties($properties);

        if ($causer) {
            $logger->causedBy($causer);
        }
        if ($subject) {
            $logger->performedOn($subject);
        }

        $activity = $logger->log($description);
        $activity->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
    }
}
