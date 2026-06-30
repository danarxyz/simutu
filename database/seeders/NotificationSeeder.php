<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Notifikasi database Filament (lonceng) untuk tiap user. Sebagian unread agar
 * badge lonceng terisi. Mengikuti ADR-019 (notification bell strategy).
 *
 * Idempotent: dilewati bila sudah ada notifikasi database.
 */
class NotificationSeeder extends Seeder
{
    public function run(): void
    {
        if (DatabaseNotification::query()->exists()) {
            return;
        }

        $admin     = User::where('username', 'admin')->first();
        $managers  = User::whereIn('username', ['manager.igd', 'manager.ranap', 'manager.lab'])->get();
        $operators = User::whereIn('username', ['operator.igd', 'operator.ranap', 'operator.lab'])->get();

        if ($admin) {
            $this->send($admin, 'Permintaan Revisi Baru', 'Unit Rawat Inap mengajukan permintaan revisi periode Mei 2026.', 'warning', daysAgo: 0, read: false);
            $this->send($admin, 'Export PDF Selesai', 'Laporan INM Tahunan 2025 siap diunduh di Export History.', 'success', daysAgo: 1, read: true);
            $this->send($admin, 'Anda Ditunjuk sebagai Penanda Tangan', 'Dokumen Laporan IMP-RS Triwulan I 2026 perlu tanda tangan Anda.', 'info', daysAgo: 2, read: false);
        }

        foreach ($operators as $op) {
            $this->send($op, 'Pengingat Grace Period', 'Batas akhir pengisian indikator bulan lalu tinggal 2 hari. Segera lengkapi data.', 'warning', daysAgo: 0, read: false);
            $this->send($op, 'Periode Dikunci', 'Periode pengisian bulan lalu telah dikunci otomatis. Hubungi admin untuk pembukaan.', 'danger', daysAgo: 3, read: true);
        }

        foreach ($managers as $mgr) {
            $this->send($mgr, 'Permintaan Revisi Disetujui', 'Permintaan revisi unit Anda telah disetujui admin. Silakan perbaiki data.', 'success', daysAgo: 1, read: false);
            $this->send($mgr, 'Export Unit Selesai', 'Laporan unit Anda siap diunduh di Export History.', 'success', daysAgo: 5, read: true);
        }
    }

    private function send(User $user, string $title, string $body, string $type, int $daysAgo, bool $read): void
    {
        $notification = Notification::make()->title($title)->body($body);
        match ($type) {
            'success' => $notification->success(),
            'warning' => $notification->warning(),
            'danger'  => $notification->danger(),
            default   => $notification->info(),
        };
        $notification->sendToDatabase($user);

        $latest = $user->notifications()->latest()->first();
        if ($latest) {
            $at = Carbon::now()->subDays($daysAgo)->setTime(random_int(8, 16), random_int(0, 59));
            $latest->forceFill([
                'created_at' => $at,
                'updated_at' => $at,
                'read_at'    => $read ? $at->copy()->addHours(1) : null,
            ])->save();
        }
    }
}
