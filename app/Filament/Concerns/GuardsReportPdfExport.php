<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Admin\Resources\SignatureRoleResource;
use App\Services\ReportSignatureRequirementService;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;

trait GuardsReportPdfExport
{
    protected function reportSignaturesAreIncomplete(string $reportType, array $filters): bool
    {
        $requirements = app(ReportSignatureRequirementService::class)->inspect($reportType, $filters);

        if ($requirements->isReady()) {
            return false;
        }

        $notification = Notification::make()
            ->title('Dokumen belum siap diekspor')
            ->body("Lengkapi penanda tangan berikut:\n".$requirements->message())
            ->persistent()
            ->warning();

        if (auth()->user()?->hasRole('admin')) {
            $notification->actions([
                NotificationAction::make('manageSigners')
                    ->label('Atur Penanda Tangan')
                    ->url(SignatureRoleResource::getUrl()),
            ]);
        } elseif (collect($requirements->issues)->contains('user_id', auth()->id())) {
            $notification->actions([
                NotificationAction::make('completeProfile')
                    ->label('Lengkapi TTD di Profil')
                    ->url(route('filament.unit.auth.profile')),
            ]);
        }

        $notification->send();

        return true;
    }
}
