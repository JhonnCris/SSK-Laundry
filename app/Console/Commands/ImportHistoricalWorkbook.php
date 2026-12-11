<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Services\HistoricalFormulaAuditor;
use App\Services\HistoricalWorkbookReader;
use App\Services\HistoricalWorkbookReconciler;
use App\Services\NovemberWorkbookLayoutAdapter;

class ImportHistoricalWorkbook extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'historical:import-workbook
                            {workbook : Absolute path to the confidential source workbook}
                            {--apply : Persist a reviewed import batch; omitted means dry-run only}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Historical workbook migration is disabled for this release';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->error('Historical workbook migration is disabled for this release. No workbook or database was accessed.');

        return self::FAILURE;
    }

    private function discontinuedReconciliation(HistoricalWorkbookReader $reader, NovemberWorkbookLayoutAdapter $adapter, HistoricalWorkbookReconciler $reconciler, HistoricalFormulaAuditor $formulaAuditor): int
    {
        $path = (string) $this->argument('workbook');

        if (! is_file($path) || ! is_readable($path)) {
            $this->error('Workbook cannot be read. No database changes were made.');

            return self::FAILURE;
        }

        $requiredSheets = [
            'NOVEMBER-SELF SERVICE' => 'self_service',
            'NOVEMBER- DROP OFF' => 'drop_off',
        ];

        try {
            $sheetNames = $reader->sheetNames($path);
        } catch (\RuntimeException) {
            $this->error('Workbook is not a readable XLSX archive. No database changes were made.');

            return self::FAILURE;
        }

        if (array_diff(array_keys($requiredSheets), $sheetNames) !== []) {
            $this->error('Workbook does not contain both required November ledgers. No database changes were made.');

            return self::FAILURE;
        }

        if (! $this->option('apply')) {
            $blocks = [];
            $formulaAudits = [];
            foreach ($requiredSheets as $sheetName => $type) {
                $sheet = $reader->worksheet($path, $sheetName);
                $sheetBlocks = $adapter->blocks($sheet, $type);
                $blocks = array_merge($blocks, array_map(function (array $block) use ($sheetName): array {
                    $block['worksheet'] = $sheetName;

                    return $block;
                }, $sheetBlocks));
                $rowCount = array_sum(array_map(fn (array $block): int => count($block['rows']), $sheetBlocks));
                $formulaAudits[] = $formulaAuditor->audit($sheet);
                $this->line("Dry-run {$type}: blocks=".count($sheetBlocks).", rows={$rowCount}.");
            }
            $staffMap = DB::table('staff')->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower(trim($name)) => $id])->all();
            $productMap = DB::table('inventory_items')->select('id', 'name')->get()
                ->groupBy(fn (object $product): string => preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($product->name))) ?? '')
                ->filter(fn ($products): bool => $products->count() === 1)
                ->map(fn ($products): int => (int) $products->first()->id)
                ->all();
            $reconciliation = $reconciler->reconcile($blocks, $staffMap, $productMap);
            $privatePath = storage_path('app/private');
            if (! is_dir($privatePath)) {
                mkdir($privatePath, 0700, true);
            }
            $quarantined = $reconciliation['quarantined'];
            file_put_contents($privatePath.'/historical-financial-summary-review.json', json_encode(['entries' => $reconciliation['financialSummaries']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            file_put_contents($privatePath.'/historical-out-of-period-review.json', json_encode(['entries' => $reconciliation['excluded']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            file_put_contents($privatePath.'/historical-date-block-review.json', json_encode(['entries' => array_values(array_filter($quarantined, fn (array $entry): bool => in_array($entry['reason'], ['unresolved_date', 'out_of_period_row'], true)))], JSON_PRETTY_PRINT));
            $formulaEntries = array_merge(...array_map(fn (array $audit): array => $audit['discrepancy_entries'], $formulaAudits));
            $paymentEntries = array_values(array_filter($quarantined, fn (array $entry): bool => $entry['reason'] === 'invalid_payment'));
            foreach ($paymentEntries as &$paymentEntry) {
                $paymentEntry['formula_overlap'] = array_values(array_filter($formulaEntries, fn (array $formula): bool => $formula['coordinate'] === $paymentEntry['payment_coordinate'] || $formula['coordinate'] === $paymentEntry['total_coordinate']));
            }
            unset($paymentEntry);
            file_put_contents($privatePath.'/historical-payment-row-review.json', json_encode(['entries' => $paymentEntries, 'formula_discrepancies' => $formulaEntries], JSON_PRETTY_PRINT));
            file_put_contents($privatePath.'/historical-product-alias-review.json', json_encode(['entries' => array_values(array_filter($quarantined, fn (array $entry): bool => $entry['reason'] === 'unmapped_product'))], JSON_PRETTY_PRINT));
            $fingerprintCandidates = $reconciliation['eligible'];
            usort($fingerprintCandidates, fn (array $left, array $right): int => [
                $left['source']['worksheet'] ?? '', $left['source']['block'] ?? 0, $left['source']['row'] ?? 0,
            ] <=> [
                $right['source']['worksheet'] ?? '', $right['source']['block'] ?? 0, $right['source']['row'] ?? 0,
            ]);
            $fingerprintJson = json_encode($fingerprintCandidates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            file_put_contents($privatePath.'/historical-candidate-fingerprint.json', json_encode([
                'count' => count($fingerprintCandidates),
                'sha256' => hash('sha256', $fingerprintJson ?: ''),
                'candidates' => $fingerprintCandidates,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $formulaAudits[] = $formulaAuditor->audit($reader->worksheet($path, 'SUMMARY'));
            $reasonCounts = array_count_values(array_column($reconciliation['quarantined'], 'reason'));
            $this->line('Reconciliation: valid_candidates='.$reconciliation['summary']['valid_candidates'].', eligible_import_candidates='.$reconciliation['summary']['eligible_import_candidates'].', unresolved_staff_candidates='.$reconciliation['summary']['unresolved_staff_candidates'].', excluded_blocks='.$reconciliation['summary']['excluded_blocks'].', quarantined_rows='.$reconciliation['summary']['quarantined_rows'].'.');
            $this->line('Mappings: mapped_staff='.($reconciliation['summary']['valid_candidates'] > 0 ? 'available' : 'none').', unresolved='.json_encode($reasonCounts).'.');
            $this->line('Formula audit: formula_cells='.array_sum(array_column($formulaAudits, 'formula_cells')).', checked_sums='.array_sum(array_column($formulaAudits, 'checked_sums')).', discrepancies='.array_sum(array_column($formulaAudits, 'discrepancies')).'.');
            $this->info('Dry run validated the required November ledgers. No database changes were made.');

            return self::SUCCESS;
        }

        $this->error('Apply mode is intentionally unavailable until row mapping, reconciliation, and isolated import validation are complete.');

        return self::FAILURE;
    }
}
