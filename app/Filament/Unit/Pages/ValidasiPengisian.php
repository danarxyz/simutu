<?php

namespace App\Filament\Unit\Pages;

use App\Models\SubmissionPeriod;
use App\Models\User;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

class ValidasiPengisian extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'Validasi Pengisian';

    protected static ?string $title = 'Validasi Pengisian Bulanan';

    protected static ?string $slug = 'validasi-pengisian';

    protected static \UnitEnum|string|null $navigationGroup = 'Pengisian Harian';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.unit.pages.validasi-pengisian';

    public array $pendingPeriods = [];

    public array $approvedPeriods = [];

    public array $rejectedPeriods = [];

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->hasRole('penanggungjawab_unit');
    }

    public function mount(): void
    {
        $this->loadPeriods();
    }

    private function loadPeriods(): void
    {
        $unitIds = Auth::user()->units()->pluck('units.id');

        $periods = SubmissionPeriod::whereIn('unit_id', $unitIds)
            ->whereIn('validation_status', ['pending', 'approved', 'rejected'])
            ->with(['unit', 'indicatorValidations'])
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->get();

        $this->pendingPeriods = $periods
            ->where('validation_status', 'pending')
            ->map(fn ($p) => $this->formatPeriod($p))
            ->values()
            ->toArray();

        $this->rejectedPeriods = $periods
            ->where('validation_status', 'rejected')
            ->map(fn ($p) => $this->formatPeriod($p))
            ->values()
            ->toArray();

        $this->approvedPeriods = $periods
            ->where('validation_status', 'approved')
            ->map(fn ($p) => $this->formatPeriod($p))
            ->values()
            ->toArray();
    }

    private function formatPeriod(SubmissionPeriod $p): array
    {
        $monthParam = $p->period_year.'-'.str_pad((string) $p->period_month, 2, '0', STR_PAD_LEFT);
        $totalValidated = $p->indicatorValidations->count();
        $totalApproved = $p->indicatorValidations->where('status', 'approved')->count();

        return [
            'id' => $p->id,
            'unit_name' => $p->unit->name,
            'month_year' => Carbon::create($p->period_year, $p->period_month)->translatedFormat('F Y'),
            'submitted_at' => $p->submitted_at?->translatedFormat('d M Y, H:i') ?? '-',
            'validated_at' => $p->validated_at?->translatedFormat('d M Y, H:i') ?? '-',
            'total_validated' => $totalValidated,
            'total_approved' => $totalApproved,
            'review_url' => Filament::getPanel('unit')->getUrl()
                .'/riwayat-harian?unit_id='.$p->unit_id.'&month='.$monthParam,
        ];
    }
}
