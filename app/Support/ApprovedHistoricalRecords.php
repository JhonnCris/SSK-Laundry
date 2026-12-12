<?php

namespace App\Support;

use Illuminate\Support\Collection;

class ApprovedHistoricalRecords
{
    public const SOURCE_ARTIFACT_HASH = 'ED055F94E9F477066D69C9DB6576495293B9D9B06C54E1562A82CB40E90A9865';

    /** @var list<array{0:int,1:string,2:float,3:string}> */
    private const ROWS = [
        [959, '2026-11-17', 145, 'Wash:55|Dry:90'], [965, '2026-11-17', 385, 'Wash:220|Dry:165'], [966, '2026-11-17', 110, 'Wash:110'], [967, '2026-11-17', 140, 'Wash:65|Dry:75'], [1021, '2026-11-18', 340, 'Wash:175|Dry:165'], [1075, '2026-11-19', 230, 'Wash:110|Dry:120'], [1076, '2026-11-19', 65, 'Wash:65'], [1137, '2026-11-20', 340, 'Wash:175|Dry:165'], [1139, '2026-11-20', 220, 'Wash:130|Dry:90'],
        [1196, '2026-11-21', 110, 'Wash:110'], [1201, '2026-11-21', 130, 'Wash:130'], [1202, '2026-11-21', 130, 'Wash:130'], [1204, '2026-11-21', 65, 'Wash:65'], [1206, '2026-11-21', 140, 'Wash:65|Dry:75'], [1207, '2026-11-21', 220, 'Wash:130|Dry:90'], [1256, '2026-11-22', 195, 'Wash:195'], [1258, '2026-11-22', 65, 'Wash:65'], [1260, '2026-11-22', 295, 'Wash:175|Dry:120'], [1261, '2026-11-22', 65, 'Wash:65'], [1269, '2026-11-22', 165, 'Wash:65|Dry:100'],
        [1318, '2026-11-23', 140, 'Wash:65|Dry:75'], [1323, '2026-11-23', 220, 'Wash:130|Dry:90'], [1377, '2026-11-24', 345, 'Wash:165|Dry:180'], [1382, '2026-11-24', 285, 'Wash:110|Dry:175'], [1383, '2026-11-24', 110, 'Wash:110'], [1384, '2026-11-24', 55, 'Wash:55'], [1497, '2026-11-26', 65, 'Wash:65'], [1499, '2026-11-26', 140, 'Wash:65|Dry:75'], [1555, '2026-11-27', 130, 'Wash:130'], [1557, '2026-11-27', 110, 'Wash:110'],
        [1614, '2026-11-28', 195, 'Wash:195'], [1615, '2026-11-28', 130, 'Wash:130'], [1620, '2026-11-28', 65, 'Wash:65'], [1627, '2026-11-28', 65, 'Wash:65'], [1628, '2026-11-28', 460, 'Wash:220|Dry:240'], [1633, '2026-11-28', 280, 'Wash:130|Dry:150'], [1675, '2026-11-29', 435, 'Wash:435'], [1676, '2026-11-29', 165, 'Wash:65|Dry:100'], [1678, '2026-11-29', 65, 'Wash:65'], [1736, '2026-11-30', 280, 'Wash:130|Dry:150'],
    ];

    /** @return Collection<int, array<string, mixed>> */
    public static function records(): Collection
    {
        return collect(self::ROWS)->map(function (array $row): array {
            [$sourceRow, $date, $total, $services] = $row;
            $sourceIdentity = "NOV26-SS-R{$sourceRow}";
            $serviceLines = collect(explode('|', $services))->map(function (string $service): array {
                [$name, $charge] = explode(':', $service, 2);

                return ['name' => $name, 'charge' => (float) $charge];
            })->all();

            return ['source_identity' => $sourceIdentity, 'operation_id' => 'hist-nov26-ss-r'.$sourceRow, 'source_fingerprint' => hash('sha256', implode('|', [$sourceIdentity, $date, $total, 'BG'.$sourceRow, $services])), 'historical_date' => $date, 'transaction_type' => 'self_service', 'service_summary' => collect($serviceLines)->pluck('name')->implode(' · '), 'service_lines' => $serviceLines, 'recorded_total' => $total, 'customer_reference' => null, 'payment_amount' => null, 'outstanding_amount' => null, 'lifecycle_status' => null, 'staff_reference' => null, 'source_worksheet' => 'NOVEMBER-SELF SERVICE', 'source_row' => $sourceRow];
        })->values();
    }

    public static function manifestHash(): string
    {
        $manifest = self::records()->map(fn (array $record): array => [$record['source_identity'], $record['operation_id'], $record['source_fingerprint'], $record['historical_date'], $record['recorded_total'], $record['service_lines']])->all();

        return hash('sha256', json_encode($manifest, JSON_THROW_ON_ERROR));
    }

    public static function total(): float
    {
        return (float) self::records()->sum('recorded_total');
    }
}
