<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\ReportSignatureRequirements;
use App\Models\SignatureRole;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

final class ReportSignatureRequirementService
{
    public function inspect(string $reportType, array $filters = []): ReportSignatureRequirements
    {
        $issues = [];

        foreach (['verifikasi' => 'Verifikasi', 'mengetahui' => 'Mengetahui'] as $slot => $label) {
            $role = $this->resolveRole($slot, $reportType);

            if (! $role) {
                $issues[] = $this->issue($slot, $label, 'role_missing', "Pejabat {$label} belum ditentukan.");

                continue;
            }

            $issue = $this->inspectUser($slot, $label, $role->user, $role->label_jabatan);
            if ($issue) {
                $issues[] = $issue;
            }
        }

        if ($reportType === 'unit') {
            $issue = $this->inspectUnitManager((int) ($filters['unit_id'] ?? 0));
            if ($issue) {
                $issues[] = $issue;
            }
        }

        return new ReportSignatureRequirements($issues);
    }

    private function resolveRole(string $slot, string $reportType): ?SignatureRole
    {
        return SignatureRole::with('user')
            ->where('slot', $slot)
            ->whereIn('applies_to', [$reportType, 'all'])
            ->orderByRaw('CASE WHEN applies_to = ? THEN 0 ELSE 1 END', [$reportType])
            ->orderBy('id')
            ->first();
    }

    private function inspectUnitManager(int $unitId): ?array
    {
        if ($unitId < 1) {
            return $this->issue('disusun_oleh', 'Disusun Oleh', 'unit_missing', 'Unit laporan belum dipilih.');
        }

        $manager = User::whereHas('roles', fn ($query) => $query->where('name', 'penanggungjawab_unit'))
            ->whereHas('units', fn ($query) => $query->where('unit_id', $unitId))
            ->with(['units' => fn ($query) => $query->where('units.id', $unitId)])
            ->first();

        if (! $manager) {
            return $this->issue('disusun_oleh', 'Disusun Oleh', 'unit_manager_missing', 'Penanggung jawab unit untuk Disusun Oleh belum ditentukan.');
        }

        $position = $manager->units->first()?->pivot?->jabatan_ttd;

        return $this->inspectUser('disusun_oleh', 'Disusun Oleh', $manager, $position);
    }

    private function inspectUser(string $slot, string $label, ?User $user, ?string $position): ?array
    {
        if (! $user) {
            return $this->issue($slot, $label, 'user_missing', "Pengguna untuk {$label} tidak tersedia.");
        }

        if (! $user->is_active) {
            return $this->issue($slot, $label, 'user_inactive', "{$user->name} untuk {$label} sedang tidak aktif.", $user->id);
        }

        if (blank($position)) {
            return $this->issue($slot, $label, 'position_missing', "Jabatan {$label} untuk {$user->name} belum diisi.", $user->id);
        }

        if (blank($user->signature_path)) {
            return $this->issue($slot, $label, 'signature_missing', "TTD digital {$user->name} untuk {$label} belum diunggah.", $user->id);
        }

        if (! Storage::disk('local')->exists($user->signature_path)) {
            return $this->issue($slot, $label, 'signature_processing', "TTD digital {$user->name} untuk {$label} belum siap. Tunggu beberapa detik lalu coba lagi.", $user->id);
        }

        return null;
    }

    private function issue(string $slot, string $label, string $code, string $message, ?int $userId = null): array
    {
        return [
            'slot' => $slot,
            'label' => $label,
            'code' => $code,
            'message' => $message,
            'user_id' => $userId,
        ];
    }
}
