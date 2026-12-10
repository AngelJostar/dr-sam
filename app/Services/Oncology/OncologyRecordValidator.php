<?php

namespace App\Services\Oncology;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\{Rule, ValidationException};

class OncologyRecordValidator
{
    public const SCHEDULE = 'klini.centro-oncologico.demo.2';
    private const CHAIRS = ['valle' => 4, 'roma' => 3, 'satelite' => 3];

    public function validate(string $key, array $value): array
    {
        if ($key === self::SCHEDULE) return $this->schedule($value);
        if (preg_match('/^klini\.centro-oncologico\.catalogo\.producto\.v1\.([a-zA-Z0-9_-]{1,80})$/D', $key, $match)) {
            $product = Validator::make($value, [
                'id' => ['required', Rule::in([$match[1]])], 'active' => 'required|boolean',
                'product' => 'required|string|max:150', 'dose' => 'nullable|string|max:150',
                'presentation' => 'nullable|string|max:150', 'brand' => 'nullable|string|max:150',
                'stability' => 'nullable|string|max:150', 'barcode' => 'nullable|string|max:150',
                'minPrice' => 'nullable|numeric|min:0|max:999999999.99', 'lastPrice' => 'nullable|numeric|min:0|max:999999999.99',
                'minDate' => 'nullable|date_format:Y-m-d', 'lastDate' => 'nullable|date_format:Y-m-d',
            ])->validate();
            $product['active'] = (bool) $product['active'];

            return $product;
        }
        if (preg_match('/^klini\.oncologia\.precio\.v1\.(general|nube)\.([a-zA-Z0-9_-]{1,80})$/D', $key)) {
            $price = Validator::make($value, ['cents' => 'required|integer|min:0|max:99999999999', 'validFrom' => 'required|date_format:Y-m-d'])->validate();
            $price['cents'] = (int) $price['cents'];

            return $price;
        }
        throw ValidationException::withMessages(['key' => 'Este tipo de registro no pertenece al Centro oncológico.']);
    }

    private function schedule(array $value): array
    {
        $rules = ['visits' => 'present|array|list|max:2000', 'blocks' => 'present|array|list|max:2000', 'hours' => 'present|array|max:1000'];
        foreach (['visits', 'blocks'] as $type) {
            $rules[$type.'.*'] = 'array:id,branch,chair,start,end,date'.($type === 'visits' ? ',patient,status' : '');
            $rules[$type.'.*.id'] = 'required|string|alpha_dash:ascii|max:80|distinct';
            $rules[$type.'.*.branch'] = ['required', Rule::in(array_keys(self::CHAIRS))];
            $rules[$type.'.*.chair'] = 'required|integer|min:1|max:4';
            $rules[$type.'.*.start'] = 'required|integer|min:0|max:1410|multiple_of:30';
            $rules[$type.'.*.end'] = 'required|integer|min:30|max:1440|multiple_of:30';
            $rules[$type.'.*.date'] = 'required|date_format:Y-m-d';
        }
        $rules['visits.*.patient'] = 'required|integer|min:0|max:13';
        $rules['visits.*.status'] = 'required|integer|min:0|max:2';
        $rules['hours.*'] = 'array:start,end,closed';
        $rules['hours.*.start'] = 'required|integer|min:0|max:1410|multiple_of:30';
        $rules['hours.*.end'] = 'required|integer|min:30|max:1440|multiple_of:30';
        $rules['hours.*.closed'] = 'required|boolean';
        $data = Validator::make($value, $rules)->validate();
        foreach (['visits', 'blocks'] as $type) {
            foreach ($data[$type] as &$row) {
                foreach ($type === 'visits' ? ['chair', 'start', 'end', 'patient', 'status'] : ['chair', 'start', 'end'] as $field) $row[$field] = (int) $row[$field];
            }
            unset($row);
        }
        foreach ($data['hours'] as &$hours) {
            $hours = ['start' => (int) $hours['start'], 'end' => (int) $hours['end'], 'closed' => (bool) $hours['closed']];
        }
        unset($hours);
        foreach ($data['hours'] as $key => $hours) {
            if (!preg_match('/^(valle|roma|satelite)\|([0-9]{4}-[0-9]{2}-[0-9]{2})$/D', $key, $match)
                || Validator::make(['date' => $match[2] ?? null], ['date' => 'required|date_format:Y-m-d'])->fails()
                || $hours['start'] >= $hours['end']) $this->invalidSchedule();
        }
        $chairs = $patients = [];
        foreach (array_merge($data['visits'], $data['blocks']) as $row) {
            $hours = $data['hours'][$row['branch'].'|'.$row['date']] ?? ['start' => 480, 'end' => 1080, 'closed' => false];
            if ($hours['closed'] || $row['start'] >= $row['end'] || $row['chair'] > self::CHAIRS[$row['branch']]
                || $row['start'] < $hours['start'] || $row['end'] > $hours['end']) $this->invalidSchedule();
            $chairs[$row['branch'].'|'.$row['date'].'|'.$row['chair']][] = $row;
            if (isset($row['patient'])) $patients[$row['date'].'|'.$row['patient']][] = $row;
        }
        foreach (array_merge(array_values($chairs), array_values($patients)) as $slots) {
            usort($slots, fn ($a, $b) => $a['start'] <=> $b['start']);
            $end = -1;
            foreach ($slots as $slot) {
                if ($slot['start'] < $end) $this->invalidSchedule();
                $end = $slot['end'];
            }
        }

        return $data;
    }

    private function invalidSchedule(): never
    {
        throw ValidationException::withMessages(['value' => 'Revisa la disponibilidad: el horario, el sillón o el paciente tiene un conflicto.']);
    }
}
