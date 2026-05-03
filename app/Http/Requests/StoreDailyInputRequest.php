<?php

namespace App\Http\Requests;

use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

class StoreDailyInputRequest extends FormRequest
{
    public function authorize(): bool
    {
        $mapping = IndicatorUnitMapping::find($this->mapping_id);

        return $mapping && auth()->user()->units->pluck('id')->contains($mapping->unit_id);
    }

    public function rules(): array
    {
        return [
            'numerator_value' => ['required', 'numeric', 'min:0'],
            'denominator_value' => ['required', 'numeric', 'min:0'],
            'input_date' => ['required', 'date', 'before_or_equal:today'],
            'mapping_id' => ['required', 'exists:indicator_unit_mappings,id'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $n = $this->numerator_value;
            $d = $this->denominator_value;

            if ($d == 0 && $n > 0) {
                $validator->errors()->add('numerator_value', 'Numerator harus 0 jika Denominator 0.');
            }

            if ($d > 0 && $n > $d) {
                $validator->errors()->add('numerator_value', 'Numerator tidak boleh melebihi Denominator.');
            }

            $this->validatePeriodOpen($validator);
        });
    }

    private function validatePeriodOpen($validator): void
    {
        if ($validator->errors()->has('mapping_id') || $validator->errors()->has('input_date')) {
            return;
        }

        $mapping = IndicatorUnitMapping::find($this->mapping_id);
        if (! $mapping) {
            return;
        }

        $date = Carbon::parse($this->input_date);

        $isOpen = SubmissionPeriod::where('unit_id', $mapping->unit_id)
            ->where('period_month', $date->month)
            ->where('period_year', $date->year)
            ->where('is_open', true)
            ->exists();

        if (! $isOpen) {
            $validator->errors()->add('input_date', 'Periode untuk tanggal ini sudah terkunci atau belum dibuka.');
        }
    }
}
