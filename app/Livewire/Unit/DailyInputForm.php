<?php

namespace App\Livewire\Unit;

use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class DailyInputForm extends Component
{
    public $mapping_id;

    public $input_date;

    public $numerator_value = 0;

    public $denominator_value = 0;

    public $is_locked = false;

    public ?string $loadedUpdatedAt = null;

    public bool $noPatient = false;

    public function mount($mapping_id, $date = null)
    {
        $this->mapping_id = $mapping_id;
        $this->input_date = $date ?: now()->format('Y-m-d');
        $this->loadData();
    }

    public function loadData()
    {
        $date = Carbon::parse($this->input_date);

        $unit_id = method_exists(Auth::user(), 'currentUnitId')
            ? Auth::user()->currentUnitId()
            : (Auth::user()->units()->first()?->id ?? 0);

        $period = SubmissionPeriod::where('unit_id', $unit_id)
            ->where('period_month', $date->month)
            ->where('period_year', $date->year)
            ->first();

        $this->is_locked = $period ? ! $period->is_effectively_open : true;

        $input = DailyInput::where('mapping_id', $this->mapping_id)
            ->where('input_date', $this->input_date)
            ->first();

        if ($input) {
            $this->numerator_value = $input->numerator_value;
            $this->denominator_value = $input->denominator_value;
            $this->noPatient = $input->numerator_value == 0 && $input->denominator_value == 0;
            $this->loadedUpdatedAt = $input->updated_at?->toJSON();
        } else {
            $this->numerator_value = 0;
            $this->denominator_value = 0;
            $this->noPatient = false;
            $this->loadedUpdatedAt = null;
        }
    }

    public function save()
    {
        // Re-query from DB — period may have been locked since mount
        $date = Carbon::parse($this->input_date);
        $unitId = method_exists(Auth::user(), 'currentUnitId')
            ? Auth::user()->currentUnitId()
            : (Auth::user()->units()->first()?->id ?? 0);

        $periodOpen = SubmissionPeriod::where('unit_id', $unitId)
            ->where('period_month', $date->month)
            ->where('period_year', $date->year)
            ->effectivelyOpen()
            ->exists();

        if (! $periodOpen) {
            session()->flash('error', 'Periode ini sudah terkunci.');

            return;
        }

        if ($this->noPatient) {
            $this->numerator_value = 0;
            $this->denominator_value = 0;
        }

        $this->validate([
            'numerator_value' => 'required|numeric|min:0|max:'.DailyInput::NILAI_MAKS,
            'denominator_value' => 'required|numeric|min:0|max:'.DailyInput::NILAI_MAKS,
        ]);

        $bolehLebih = IndicatorUnitMapping::with('bookIndicator.indicator')
            ->find($this->mapping_id)?->bookIndicator?->bolehMelebihi() ?? false;

        if ($bolehLebih && $this->denominator_value <= 0) {
            $this->addError('denominator_value', 'Denumerator harus lebih dari 0.');

            return;
        }

        if ($this->denominator_value == 0 && $this->numerator_value > 0) {
            $this->addError('numerator_value', 'Numerator harus 0 jika Denumerator 0.');

            return;
        }
        if (! $bolehLebih && $this->denominator_value > 0 && $this->numerator_value > $this->denominator_value) {
            $this->addError('numerator_value', 'Numerator tidak boleh melebihi Denumerator.');

            return;
        }

        try {
            $currentInput = DailyInput::where('mapping_id', $this->mapping_id)
                ->where('input_date', $this->input_date)
                ->first();

            $currentUpdatedAt = $currentInput?->updated_at?->toJSON();
            if ($currentUpdatedAt !== $this->loadedUpdatedAt) {
                $this->loadData();
                session()->flash('error', 'Data sudah berubah di sesi lain. Layar telah diperbarui, periksa kembali sebelum menyimpan.');

                return;
            }

            $input = DailyInput::updateOrCreate(
                ['mapping_id' => $this->mapping_id, 'input_date' => $this->input_date],
                [
                    'numerator_value' => $this->numerator_value,
                    'denominator_value' => $this->denominator_value,
                    'entered_by' => Auth::id(),
                ]
            );
            $this->loadedUpdatedAt = $input->updated_at?->toJSON();
            session()->flash('message', 'Data berhasil disimpan.');
        } catch (UniqueConstraintViolationException $e) {
            $this->loadData();
            session()->flash('error', 'Data untuk tanggal ini sudah diinput. Layar telah diperbarui.');
        }
    }

    public function render()
    {
        return view('livewire.unit.daily-input-form');
    }
}
