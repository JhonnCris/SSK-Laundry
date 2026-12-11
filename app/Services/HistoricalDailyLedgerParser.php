<?php

namespace App\Services;

class HistoricalDailyLedgerParser
{
    /** @return array{candidates: array<int, array<string, mixed>>, rejected: array<int, array<string, string>>} */
    public function parse(array $blocks, array $staffMap, array $productMap): array
    {
        $candidates = [];
        $rejected = [];

        foreach ($blocks as $blockIndex => $block) {
            $staffId = $staffMap[$this->key($block['staff'] ?? '')] ?? null;
            foreach ($block['rows'] ?? [] as $rowIndex => $row) {
                $services = $row['services'] ?? [];
                $products = $row['products'] ?? [];
                if ($staffId === null || ! $this->productsExist($products, $productMap)) {
                    $rejected[] = ['block' => (string) $blockIndex, 'row' => (string) $rowIndex, 'reason' => $staffId === null ? 'unmapped_staff' : 'unmapped_product'];

                    continue;
                }
                $lineTotal = array_sum(array_map(
                    fn ($line) => (float) $line['quantity'] * (float) $line['price'],
                    array_merge($services, $products),
                ));
                $total = (float) ($row['total'] ?? $row['paid'] ?? $lineTotal);
                $candidates[] = ['source_block' => $blockIndex, 'source_row' => $rowIndex, 'transaction_date' => $row['date'] ?? $block['date'] ?? null, 'staff_id' => $staffId, 'customer_name' => filled($row['customer'] ?? null) ? $row['customer'] : null, 'transaction_type' => $services === [] ? 'product_only' : $block['type'], 'services' => $services, 'products' => $products, 'total' => $total, 'payment_amount' => (float) ($row['paid'] ?? $total)];
            }
        }

        return compact('candidates', 'rejected');
    }

    private function key(string $value): string { return mb_strtolower(trim($value)); }
    private function productsExist(array $products, array $productMap): bool { foreach ($products as $product) { if (! isset($productMap[$this->key($product['name'] ?? '')])) return false; } return true; }
}
