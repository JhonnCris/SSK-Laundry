<?php

namespace App\Services;

class HistoricalFormulaAuditor
{
    /** @return array{formula_cells: int, checked_sums: int, discrepancies: int, unsupported_formulas: int} */
    public function audit(array $sheet): array
    {
        $formulaCells = 0;
        $checkedSums = 0;
        $discrepancies = 0;
        $discrepancyEntries = [];
        foreach ($sheet['cells'] ?? [] as $coordinate => $cell) {
            $formula = $cell['formula'] ?? null;
            if (! is_string($formula) || $formula === '') {
                continue;
            }
            $formulaCells++;
            if (preg_match('/^SUM\(([A-Z]+\d+):([A-Z]+\d+)\)$/i', $formula, $matches) !== 1) {
                continue;
            }
            $checkedSums++;
            $sum = $this->sumRange($sheet['cells'], $matches[1], $matches[2]);
            if (! is_numeric($cell['value'] ?? null) || abs($sum - (float) $cell['value']) > 0.009) {
                $discrepancies++;
                $discrepancyEntries[] = ['coordinate' => $coordinate, 'formula' => $formula, 'range' => $matches[1].':'.$matches[2], 'reason' => 'cached_sum_mismatch'];
            }
        }

        return ['formula_cells' => $formulaCells, 'checked_sums' => $checkedSums, 'discrepancies' => $discrepancies, 'unsupported_formulas' => $formulaCells - $checkedSums, 'discrepancy_entries' => $discrepancyEntries];
    }

    /** @param array<string, array{value: mixed, formula: ?string}> $cells */
    private function sumRange(array $cells, string $start, string $end): float
    {
        preg_match('/^([A-Z]+)(\d+)$/', $start, $first);
        preg_match('/^([A-Z]+)(\d+)$/', $end, $last);
        $sum = 0.0;
        for ($row = (int) $first[2]; $row <= (int) $last[2]; $row++) {
            for ($column = $this->column($first[1]); $column <= $this->column($last[1]); $column++) {
                $value = $cells[$this->letters($column).$row]['value'] ?? null;
                if (is_numeric($value)) {
                    $sum += (float) $value;
                }
            }
        }

        return $sum;
    }

    private function column(string $letters): int
    {
        return array_reduce(str_split($letters), fn (int $value, string $letter): int => $value * 26 + ord($letter) - 64, 0);
    }

    private function letters(int $column): string
    {
        $letters = '';
        while ($column > 0) {
            $letters = chr(($column - 1) % 26 + 65).$letters;
            $column = intdiv($column - 1, 26);
        }

        return $letters;
    }
}
