<?php

namespace App\Services\Institution;

use Illuminate\Support\Collection;

trait FormatsInstitutionReports
{
    private const ROW_LIMIT = 100;

    private function report(string $summary, array $metrics, array $columns, Collection $rows, string $recommendation): array
    {
        if ($rows->count() > self::ROW_LIMIT) {
            $summary .= ' Se muestran las primeras '.self::ROW_LIMIT.' filas.';
        }

        return [
            'summary' => $summary,
            'metrics' => $metrics,
            'columns' => $columns,
            'rows' => $rows->take(self::ROW_LIMIT)->values()->all(),
            'recommendation' => $recommendation,
        ];
    }
}
