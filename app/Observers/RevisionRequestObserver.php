<?php

namespace App\Observers;

use App\Enums\RevisionStatus;
use App\Enums\WaEventType;
use App\Models\RevisionRequest;
use App\Models\User;
use App\Services\WaNotificationService;
use Carbon\Carbon;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

class RevisionRequestObserver
{
    public function created(RevisionRequest $revisionRequest): void
    {
        $revisionRequest->load('submissionPeriod.unit', 'user');

        $period = $revisionRequest->submissionPeriod;
        $unit   = $period->unit;

        $context = [
            'requester_name' => $revisionRequest->user->name,
            'unit_name'      => $unit->name,
            'month_year'     => Carbon::create($period->period_year, $period->period_month, 1)
                                    ->translatedFormat('F Y'),
            'reason'         => $revisionRequest->reason,
            'admin_url'      => url('/admin/revision-requests/' . $revisionRequest->id),
        ];

        app(WaNotificationService::class)->dispatchForUnit(
            WaEventType::RevisionRequestSubmitted,
            $unit,
            $context,
        );
    }

    public function updated(RevisionRequest $revisionRequest): void
    {
        if (! $revisionRequest->wasChanged('status')) {
            return;
        }

        $revisionRequest->load('submissionPeriod.unit', 'user');

        $period    = $revisionRequest->submissionPeriod;
        $unit      = $period->unit;
        $monthYear = Carbon::create($period->period_year, $period->period_month, 1)->translatedFormat('F Y');

        match ($revisionRequest->status) {
            RevisionStatus::Approved => $this->handleApproved($revisionRequest, $period, $unit, $monthYear),
            RevisionStatus::Rejected => $this->handleRejected($revisionRequest, $unit, $monthYear),
            default                  => null,
        };
    }

    private function handleApproved(RevisionRequest $revisionRequest, $period, $unit, string $monthYear): void
    {
        $period->update([
            'is_open'     => true,
            'opened_at'   => now(),
            'opened_by'   => Auth::id(),
            'open_reason' => $revisionRequest->admin_note,
            'open_until'  => $revisionRequest->open_until,
        ]);

        $monthParam  = sprintf('%04d-%02d', $period->period_year, $period->period_month);
        $inputUrl    = url('/unit/input-harian') . '?unit_id=' . $unit->id . '&month=' . $monthParam;
        $openUntilFmt = $revisionRequest->open_until
            ? Carbon::parse($revisionRequest->open_until)->translatedFormat('d M Y, H:i')
            : null;
        $deadlineText = $openUntilFmt ? " Batas waktu: {$openUntilFmt}." : '';

        // Notify requesting user
        Notification::make()
            ->title('Pengajuan Buka Periode Disetujui')
            ->body("Periode {$monthYear} unit {$unit->name} telah dibuka. Silakan lengkapi data.{$deadlineText}")
            ->success()
            ->actions([
                NotificationAction::make('input')
                    ->label('Input Data')
                    ->url($inputUrl),
            ])
            ->sendToDatabase($revisionRequest->user);

        // Remind all admins to re-lock after corrections
        $admins = User::role('admin')->get();
        Notification::make()
            ->title('Pengingat: Kunci Kembali Periode')
            ->body("Periode {$monthYear} unit {$unit->name} dibuka untuk koreksi. Kunci kembali setelah selesai.")
            ->warning()
            ->actions([
                NotificationAction::make('lihat')
                    ->label('Lihat Pengajuan')
                    ->url(url('/admin/revision-requests/' . $revisionRequest->id)),
            ])
            ->sendToDatabase($admins);
    }

    private function handleRejected(RevisionRequest $revisionRequest, $unit, string $monthYear): void
    {
        $note = $revisionRequest->admin_note
            ? "Alasan: {$revisionRequest->admin_note}"
            : "Hubungi admin untuk informasi lebih lanjut.";

        Notification::make()
            ->title('Pengajuan Buka Periode Ditolak')
            ->body("Periode {$monthYear} unit {$unit->name} tidak dapat dibuka. {$note}")
            ->danger()
            ->sendToDatabase($revisionRequest->user);
    }
}
