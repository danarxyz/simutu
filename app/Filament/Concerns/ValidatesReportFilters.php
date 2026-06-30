<?php

namespace App\Filament\Concerns;

use App\Models\Book;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

trait ValidatesReportFilters
{
    /**
     * @param  array<int, int>|null  $allowedUnitIds
     * @return array{unit_id?: int, tampilan_periode: string, dinamis?: int|null, tahun: int}
     */
    protected function validateReportFilters(bool $requiresUnit = false, ?array $allowedUnitIds = null): array
    {
        $years = array_values(Book::availableYears());
        $years = $years === [] ? [(int) date('Y')] : array_map('intval', $years);

        $rules = [
            'tampilan_periode' => ['required', Rule::in(['bulanan', 'triwulan', 'semester', 'tahunan'])],
            'dinamis' => [
                Rule::requiredIf(fn (): bool => ($this->data['tampilan_periode'] ?? null) !== 'tahunan'),
                'nullable',
                'integer',
                Rule::when(($this->data['tampilan_periode'] ?? null) === 'bulanan', ['between:1,12']),
                Rule::when(($this->data['tampilan_periode'] ?? null) === 'triwulan', ['between:1,4']),
                Rule::when(($this->data['tampilan_periode'] ?? null) === 'semester', ['between:1,2']),
            ],
            'tahun' => ['required', 'integer', Rule::in($years)],
        ];

        if ($requiresUnit) {
            $unitRules = ['required', 'integer'];

            if ($allowedUnitIds !== null) {
                $unitRules[] = Rule::in($allowedUnitIds);
            } else {
                $unitRules[] = Rule::exists('units', 'id');
            }

            $rules['unit_id'] = $unitRules;
        }

        /** @var array{unit_id?: int, tampilan_periode: string, dinamis?: int|null, tahun: int} $validated */
        $validated = Validator::make($this->data ?? [], $rules, [
            'unit_id.required' => 'Pilih unit terlebih dahulu.',
            'unit_id.in' => 'Unit tidak valid untuk akun ini.',
            'unit_id.exists' => 'Unit tidak ditemukan.',
            'tampilan_periode.required' => 'Pilih tampilan periode terlebih dahulu.',
            'tampilan_periode.in' => 'Tampilan periode tidak valid.',
            'dinamis.required' => 'Pilih bulan/triwulan/semester terlebih dahulu.',
            'dinamis.between' => 'Periode yang dipilih tidak valid.',
            'tahun.required' => 'Pilih tahun terlebih dahulu.',
            'tahun.in' => 'Tahun tidak tersedia di buku indikator.',
        ])->validate();

        return $validated;
    }

    /**
     * Lightweight presence check for the laporan filters, used to gate the
     * "Tampilkan" button without triggering validation toasts or DB queries.
     */
    public function reportFiltersComplete(bool $requiresUnit = false): bool
    {
        $data = $this->data ?? [];
        $periode = $data['tampilan_periode'] ?? null;

        if (! in_array($periode, ['bulanan', 'triwulan', 'semester', 'tahunan'], true)) {
            return false;
        }

        if ($periode !== 'tahunan' && blank($data['dinamis'] ?? null)) {
            return false;
        }

        if (blank($data['tahun'] ?? null)) {
            return false;
        }

        return ! $requiresUnit || filled($data['unit_id'] ?? null);
    }

    /**
     * Lightweight presence check for the Figura Mutu filters.
     */
    public function figuraFiltersComplete(): bool
    {
        $data = $this->data ?? [];

        return filled($data['unit_id'] ?? null) && filled($data['year'] ?? null);
    }

    /**
     * @param  array<int, int>|null  $allowedUnitIds
     * @return array{unit_id: int, year: int}
     */
    protected function validateFiguraFilters(?array $allowedUnitIds = null): array
    {
        $years = array_values(Book::availableYears());
        $years = $years === [] ? [(int) date('Y')] : array_map('intval', $years);

        $unitRules = ['required', 'integer'];
        $unitRules[] = $allowedUnitIds === null
            ? Rule::exists('units', 'id')
            : Rule::in($allowedUnitIds);

        /** @var array{unit_id: int, year: int} $validated */
        $validated = Validator::make($this->data ?? [], [
            'unit_id' => $unitRules,
            'year' => ['required', 'integer', Rule::in($years)],
        ], [
            'unit_id.required' => 'Pilih unit terlebih dahulu.',
            'unit_id.in' => 'Unit tidak valid untuk akun ini.',
            'unit_id.exists' => 'Unit tidak ditemukan.',
            'year.required' => 'Pilih tahun terlebih dahulu.',
            'year.in' => 'Tahun tidak tersedia di buku indikator.',
        ])->validate();

        return $validated;
    }
}
