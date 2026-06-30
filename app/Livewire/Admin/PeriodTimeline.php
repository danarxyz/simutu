<?php

namespace App\Livewire\Admin;

use App\Models\Export;
use App\Models\SubmissionPeriod;
use Illuminate\Support\Collection;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

class PeriodTimeline extends Component
{
    public int $submissionPeriodId;

    private function buildTimeline(): Collection
    {
        $period = SubmissionPeriod::withoutGlobalScopes()->find($this->submissionPeriodId);

        if (! $period) {
            return collect();
        }

        $activityEvents = Activity::where('subject_type', SubmissionPeriod::class)
            ->where('subject_id', $this->submissionPeriodId)
            ->with('causer')
            ->get()
            ->map(fn (Activity $a) => [
                'type' => 'activity',
                'event' => $a->description,
                'actor' => $a->causer?->name ?? 'Sistem',
                'reason' => $a->properties->get('change_reason'),
                'properties' => $a->properties->toArray(),
                'occurred_at' => $a->created_at?->toISOString(),
                'label' => $this->labelForEvent($a->description, $a->properties->toArray()),
            ]);

        $exportEvents = Export::where('type', 'laporan_unit_pdf')
            ->with('user')
            ->get()
            ->filter(fn (Export $e) => ($e->filters['unit_id'] ?? null) == $period->unit_id
                && ($e->filters['tahun'] ?? null) == $period->period_year
                && ($e->filters['dinamis'] ?? null) == $period->period_month
            )
            ->map(fn (Export $e) => [
                'type' => 'export',
                'event' => 'export_generated',
                'actor' => $e->user?->name ?? 'Sistem',
                'reason' => null,
                'properties' => ['status' => $e->status->value, 'data_hash' => $e->data_hash],
                'occurred_at' => $e->created_at?->toISOString(),
                'label' => 'PDF laporan dibuat',
            ]);

        return $activityEvents
            ->concat($exportEvents)
            ->sortBy('occurred_at')
            ->values();
    }

    private function labelForEvent(string $event, array $props): string
    {
        $attrs = $props['attributes'] ?? [];

        if ($event === 'updated') {
            if (isset($attrs['is_open'])) {
                return $attrs['is_open'] ? 'Periode dibuka kembali' : 'Periode dikunci';
            }
            if (isset($attrs['validation_status'])) {
                return 'Status validasi diubah';
            }
            if (isset($attrs['submitted_at'])) {
                return 'Data dikirimkan';
            }
        }

        return ucfirst(str_replace('_', ' ', $event));
    }

    public function render()
    {
        return view('livewire.admin.period-timeline', [
            'timeline' => $this->buildTimeline()->toArray(),
            'period' => SubmissionPeriod::withoutGlobalScopes()
                ->with(['unit' => fn ($q) => $q->withoutGlobalScopes()])
                ->find($this->submissionPeriodId),
        ]);
    }
}
