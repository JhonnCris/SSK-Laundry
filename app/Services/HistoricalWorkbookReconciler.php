<?php

namespace App\Services;

use DateTimeImmutable;

class HistoricalWorkbookReconciler
{
    /** @return array{eligible: array<int, array<string, mixed>>, quarantined: array<int, array<string, mixed>>, summary: array<string, mixed>} */
    public function reconcile(array $blocks, array $staffMap, array $productMap): array
    {
        $eligible = [];
        $quarantined = [];
        $excluded = [];
        $financialSummaries = [];
        $excludedBlocks = 0;

        foreach ($blocks as $blockIndex => $block) {
            $date = $this->date($block['date'] ?? null);
            if ($date !== null && $date->format('Y-m') !== '2026-11') {
                $excludedBlocks++;
                foreach ($block['rows'] ?? [] as $row) {
                    $excluded[] = [
                        'worksheet' => $block['worksheet'] ?? null,
                        'block' => $block['source_block'] ?? $blockIndex,
                        'date_anchor_coordinate' => $block['date_anchor_coordinate'] ?? null,
                        'original_date' => $block['source_date'] ?? null,
                        'verified_date' => $block['date'],
                        'date_correction_reason' => $block['date_correction_reason'] ?? null,
                        'row' => $row,
                        'classification' => 'unverified_source_row',
                        'exclusion_reason' => 'out_of_period',
                    ];
                }

                continue;
            }

            foreach ($block['rows'] ?? [] as $rowIndex => $row) {
                if (isset($row['financial_summary'])) {
                    $financialSummaries[] = $row['financial_summary'] + [
                        'worksheet' => $block['worksheet'] ?? null,
                        'block' => $block['source_block'] ?? $blockIndex,
                        'source_row' => $row['source_row'] ?? $rowIndex,
                        'total_coordinate' => $row['summary_total_coordinate'] ?? $row['total_coordinate'] ?? null,
                        'cached_amount' => $row['summary_cached_amount'] ?? $row['total'] ?? null,
                    ];
                    continue;
                }
                $confirmedRecorder = ($block['worksheet'] ?? null) === 'NOVEMBER- DROP OFF'
                    && ($block['date_anchor_coordinate'] ?? null) === 'C406'
                    && in_array($row['source_row'] ?? null, [406, 407, 408, 409, 410], true)
                    && empty($block['staff']);
                $historicalStaff = $confirmedRecorder ? 'Jocelyn' : ($block['staff'] ?? null);
                $staffId = $staffMap[$this->staffKey($historicalStaff ?? '')] ?? null;
                $rowDate = $this->date($row['date'] ?? null) ?? $date;
                $reason = $rowDate === null ? 'unresolved_date' : $this->invalidRowReason($row, $productMap, $rowDate);
                if ($reason !== null) {
                $quarantined[] = [
                    'worksheet' => $block['worksheet'] ?? null,
                    'block' => $block['source_block'] ?? $blockIndex,
                    'start_row' => $block['start_row'] ?? null,
                    'end_row' => $block['end_row'] ?? null,
                    'date_anchor_coordinate' => $block['date_anchor_coordinate'] ?? null,
                    'source_date' => $block['source_date'] ?? null,
                    'normalized_date' => $block['normalized_date'] ?? null,
                    'row' => $row['source_row'] ?? $rowIndex,
                    'payment_coordinate' => $row['payment_coordinate'] ?? null,
                    'total_coordinate' => $row['total_coordinate'] ?? null,
                    'recorded_selling_price' => $row['total'] ?? null,
                    'recorded_tender' => $row['paid'] ?? null,
                    'source_business_amount' => $row['source_business_amount'] ?? null,
                    'business_cost_formula' => $row['business_cost_formula'] ?? null,
                    'business_cost_status' => $row['business_cost_status'] ?? 'unknown',
                    'products' => array_column($row['products'] ?? [], 'name'),
                    'product_source_lines' => $row['products'] ?? [],
                    'unclassified_source_items' => $row['unclassified_source_items'] ?? [],
                    'historical_staff_name' => $historicalStaff,
                    'staff_attribution_provenance' => $confirmedRecorder ? 'client_confirmed' : 'source',
                    'reason' => $reason,
                ];

                    continue;
                }

                $total = (float) $row['total'];
                $cashTendered = isset($row['paid']) ? (float) $row['paid'] : null;
                $actualCollected = $cashTendered === null ? null : min($cashTendered, $total);
                $eligible[] = [
                    'transaction_type' => $row['services'] === [] ? 'product_only' : $block['type'],
                    'total' => $total,
                    'cash_tendered' => $cashTendered,
                    'change' => $cashTendered === null ? null : max(0, $cashTendered - $total),
                    'actual_collected' => $actualCollected,
                    'paid' => $actualCollected,
                    'outstanding' => $actualCollected === null ? null : max(0, $total - $actualCollected),
                    'drop_off_markup' => $block['type'] === 'drop_off' ? (isset($row['business_cost']) ? $total - $row['business_cost'] : null) : 0.0,
                    'line_pricing_status' => 'unresolved',
                    'verified_retrieval_payment' => null,
                    'payment_chronology' => 'unknown',
                    'collection_status' => $cashTendered === null ? 'unknown' : 'provisional_from_recorded_tender',
                    'business_cost' => $row['business_cost'] ?? null,
                    'source_business_amount' => $row['source_business_amount'] ?? null,
                    'business_cost_formula' => $row['business_cost_formula'] ?? null,
                    'business_cost_status' => $row['business_cost_status'] ?? 'unknown',
                    'staff_resolved' => $staffId !== null,
                    'historical_staff_name' => $historicalStaff,
                    'source' => [
                        'worksheet' => $block['worksheet'] ?? null,
                        'block' => $block['source_block'] ?? $blockIndex,
                        'row' => $row['source_row'] ?? $rowIndex,
                        'date_anchor_coordinate' => $block['date_anchor_coordinate'] ?? null,
                        'payment_coordinate' => $row['payment_coordinate'] ?? null,
                        'total_coordinate' => $row['total_coordinate'] ?? null,
                        'cost_coordinate' => $row['cost_coordinate'] ?? null,
                        'original_date' => $row['source_date'] ?? $block['source_date'] ?? null,
                        'normalized_date' => $row['date'] ?? $block['normalized_date'] ?? $block['date'] ?? null,
                    ],
                    'services' => $row['services'] ?? [],
                    'products' => array_map(fn (array $product): array => [
                        'source_name' => $product['name'] ?? null,
                        'normalized_name' => $this->productKey($product['name'] ?? ''),
                        'catalog_id' => $productMap[$this->productKey($product['name'] ?? '')] ?? null,
                    ] + array_intersect_key($product, array_flip(['quantity', 'price', 'line_total', 'source_amount', 'source_adjacent_value', 'source_quantity', 'amount_coordinate', 'price_coordinate', 'quantity_coordinate', 'quantity_formula', 'line_pricing_status', 'sale_classification'])), $row['products'] ?? []),
                ];
                if ($confirmedRecorder) {
                    $eligible[array_key_last($eligible)]['source']['staff_attribution_provenance'] = 'client_confirmed';
                }
            }
        }

        $sales = ['self_service' => 0.0, 'drop_off' => 0.0, 'product_only' => 0.0, 'total' => 0.0];
        $collected = 0.0;
        $outstanding = 0.0;
        $paymentUnknown = false;
        $markup = 0.0;
        $markupUnresolved = false;
        $eligibleImportCandidates = 0;
        $unresolvedStaffCandidates = 0;
        foreach ($eligible as $candidate) {
            $sales[$candidate['transaction_type']] += $candidate['total'];
            $sales['total'] += $candidate['total'];
            if ($candidate['paid'] === null) {
                $paymentUnknown = true;
            } else {
                $collected += $candidate['paid'];
                $outstanding += $candidate['outstanding'];
            }
            if ($candidate['drop_off_markup'] === null) {
                $markupUnresolved = true;
            } else {
                $markup += $candidate['drop_off_markup'];
            }
            $eligibleImportCandidates++;
            if (! $candidate['staff_resolved']) {
                $unresolvedStaffCandidates++;
            }
        }

        return compact('eligible', 'quarantined', 'excluded', 'financialSummaries') + ['summary' => [
            'valid_candidates' => count($eligible),
            'eligible_import_candidates' => $eligibleImportCandidates,
            'unresolved_staff_candidates' => $unresolvedStaffCandidates,
            'excluded_blocks' => $excludedBlocks,
            'quarantined_rows' => count($quarantined),
            'sales' => $sales,
            'payments' => ['collected' => $paymentUnknown ? null : $collected, 'outstanding' => $paymentUnknown ? null : $outstanding, 'retrieval_collections' => null],
            'drop_off_markup' => $markupUnresolved ? null : $markup,
        ]];
    }

    private function invalidRowReason(array $row, array $productMap, DateTimeImmutable $date): ?string
    {
        if ($date->format('Y-m') !== '2026-11') {
            return 'out_of_period_row';
        }
        if (! is_numeric($row['total'] ?? null) || (float) $row['total'] <= 0) {
            return 'invalid_total';
        }
        if (! is_numeric($row['paid'] ?? 0) || (float) $row['paid'] < 0) {
            return 'invalid_payment';
        }
        foreach ($row['products'] ?? [] as $product) {
            if (! isset($productMap[$this->productKey($product['name'] ?? '')])) {
                return 'unmapped_product';
            }
        }
        foreach ($row['products'] ?? [] as $product) {
            if (isset($product['line_pricing_status']) && (($product['quantity'] ?? null) === null || ($product['line_total'] ?? null) === null)) {
                return 'unresolved_product_pricing';
            }
        }
        if (($row['unclassified_source_items'] ?? []) !== []) {
            return 'unclassified_product_or_supply';
        }

        return null;
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        foreach (['!Y-m-d', '!d/m/Y', '!d/m/y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || $errors['warning_count'] === 0)) {
                return $date;
            }
        }

        return null;
    }

    private function staffKey(string $value): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($value))) ?? '';
    }

    private function productKey(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($value))) ?? '';
    }
}
