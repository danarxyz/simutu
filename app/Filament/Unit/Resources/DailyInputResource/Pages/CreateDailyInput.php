<?php

namespace App\Filament\Unit\Resources\DailyInputResource\Pages;

use App\Filament\Concerns\HasOrderedFormActions;
use App\Filament\Unit\Resources\DailyInputResource;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CreateDailyInput extends CreateRecord
{
    use HasOrderedFormActions;

    protected static string $resource = DailyInputResource::class;

    protected static bool $canCreateAnother = false;

    public function mount(): void
    {
        parent::mount();

        $this->form->fill([
            'mapping_id' => request()->query('mapping_id'),
            'input_date' => request()->query('date'),
        ]);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Layer 1: N > D validation (also enforced by DB CHECK constraint as layer 3)
        $n = (float) ($data['numerator_value'] ?? 0);
        $d = (float) ($data['denominator_value'] ?? 0);

        $bolehLebih = IndicatorUnitMapping::with('bookIndicator.indicator')
            ->find($data['mapping_id'] ?? null)?->bookIndicator?->bolehMelebihi() ?? false;

        if (max($n, $d) > DailyInput::NILAI_MAKS) {
            throw ValidationException::withMessages(['data.numerator_value' => DailyInput::PESAN_NILAI_MAKS]);
        }

        if ($d === 0.0 && $n > 0.0) {
            throw ValidationException::withMessages([
                'data.numerator_value' => 'Pembilang harus 0 jika penyebut 0. Isi 0 dan 0 bila tidak ada pasien atau tindakan.',
            ]);
        }

        if (! $bolehLebih && $d > 0 && $n > $d) {
            throw ValidationException::withMessages([
                'data.numerator_value' => 'Pembilang tidak boleh melebihi penyebut. Periksa kembali nilai N dan D.',
            ]);
        }

        // Check period is open for this mapping's unit + month/year
        /** @var IndicatorUnitMapping|null $mapping */
        $mapping = IndicatorUnitMapping::find($data['mapping_id']);

        if (! $mapping) {
            throw ValidationException::withMessages([
                'data.mapping_id' => 'Indikator tidak ditemukan. Pilih indikator dari daftar yang tersedia.',
            ]);
        }

        $date = Carbon::parse($data['input_date']);

        $periodOpen = SubmissionPeriod::where('unit_id', $mapping->unit_id)
            ->where('period_month', $date->month)
            ->where('period_year', $date->year)
            ->where('is_open', true)
            ->where(fn ($q) => $q->whereNull('open_until')->orWhere('open_until', '>', now()))
            ->exists();

        if (! $periodOpen) {
            throw ValidationException::withMessages([
                'data.input_date' => 'Periode untuk tanggal ini belum dibuka atau sudah terkunci. Pilih tanggal dari periode terbuka.',
            ]);
        }

        $data['entered_by'] = Auth::id();

        return $data;
    }

    protected function handleRecordCreation(array $data): Model // @phpstan-ignore-line
    {
        // Layer 2 (6.7): catch race condition on unique(mapping_id, input_date)
        try {
            return DailyInput::create($data);
        } catch (UniqueConstraintViolationException) {
            Notification::make()
                ->title('Input sudah ada')
                ->body('Data untuk indikator dan tanggal ini sudah dimasukkan. Edit data yang ada jika perlu koreksi.')
                ->duration(5000)->warning()
                ->send();

            $this->halt();

            throw new \RuntimeException('Failed to create daily input due to unique constraint.');
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
