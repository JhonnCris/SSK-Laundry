<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\HistoricalRecord;
use App\Models\HistoricalRecordImport;
use App\Models\User;
use App\Support\ApprovedHistoricalRecords;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ImportApprovedHistoricalRecords extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'historical:import-approved-records
                            {--apply : Persist only the approved 40-record manifest}
                            {--actor-user-id= : Existing administrator accountable for an apply run}
                            {--manifest-hash= : Exact approved manifest hash required for an apply run}
                            {--source-hash= : Exact approved source artifact hash required for an apply run}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Dry-run or import only the approved isolated historical-record manifest';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $records = ApprovedHistoricalRecords::records();
        $manifestHash = ApprovedHistoricalRecords::manifestHash();
        $sourceHash = ApprovedHistoricalRecords::SOURCE_ARTIFACT_HASH;
        $firstWeek = $records->filter(fn (array $record): bool => $record['historical_date'] >= '2026-11-17' && $record['historical_date'] <= '2026-11-23');
        $secondWeek = $records->filter(fn (array $record): bool => $record['historical_date'] >= '2026-11-24' && $record['historical_date'] <= '2026-11-30');
        $summary = [
            'record_count' => $records->count(),
            'recorded_total' => ApprovedHistoricalRecords::total(),
            'week_17_23' => $firstWeek->count(),
            'week_17_23_total' => (float) $firstWeek->sum('recorded_total'),
            'week_24_30' => $secondWeek->count(),
            'week_24_30_total' => (float) $secondWeek->sum('recorded_total'),
            'manifest_hash' => $manifestHash,
            'source_hash' => $sourceHash,
            'reversal_manifest' => $records->pluck('source_identity')->all(),
        ];

        if ($summary['record_count'] !== 40 || $summary['recorded_total'] !== 7295.0 || $summary['week_17_23'] !== 22 || $summary['week_17_23_total'] !== 3915.0 || $summary['week_24_30'] !== 18 || $summary['week_24_30_total'] !== 3380.0) {
            throw new RuntimeException('Approved historical-record manifest integrity check failed. No database changes were made.');
        }

        if (! $this->option('apply')) {
            $this->table(['Records', 'Verified total', 'Nov 17–23', 'Nov 24–30'], [[40, 'PHP 7,295.00', 22, 18]]);
            $this->line("Manifest hash: {$manifestHash}");
            $this->line("Source hash: {$sourceHash}");
            $this->line('Dry run only. Re-run with --apply, an administrator actor ID, and both exact hashes to persist the isolated records.');

            return self::SUCCESS;
        }

        if ($this->option('manifest-hash') !== $manifestHash || $this->option('source-hash') !== $sourceHash) {
            $this->error('Manifest or source hash does not match the approved 40-record set. No database changes were made.');

            return self::FAILURE;
        }

        $actor = User::query()->find($this->option('actor-user-id'));
        if (! $actor || ! $actor->isAdmin()) {
            $this->error('An existing administrator --actor-user-id is required. No database changes were made.');

            return self::FAILURE;
        }

        try {
            $result = DB::transaction(function () use ($actor, $manifestHash, $sourceHash, $records, $summary): array {
                $existing = HistoricalRecordImport::query()
                    ->where('source_manifest_hash', $manifestHash)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    $validReplay = $existing->source_artifact_hash === $sourceHash
                        && $existing->record_count === 40
                        && (float) $existing->recorded_total === 7295.0
                        && $existing->records()->count() === 40
                        && (float) $existing->records()->sum('recorded_total') === 7295.0
                        && $existing->records()->whereDate('historical_date', '>=', '2026-11-17')->whereDate('historical_date', '<=', '2026-11-23')->count() === 22
                        && (float) $existing->records()->whereDate('historical_date', '>=', '2026-11-17')->whereDate('historical_date', '<=', '2026-11-23')->sum('recorded_total') === 3915.0
                        && $existing->records()->whereDate('historical_date', '>=', '2026-11-24')->whereDate('historical_date', '<=', '2026-11-30')->count() === 18
                        && (float) $existing->records()->whereDate('historical_date', '>=', '2026-11-24')->whereDate('historical_date', '<=', '2026-11-30')->sum('recorded_total') === 3380.0;
                    if (! $validReplay) {
                        throw new RuntimeException('Existing historical import conflicts with the approved manifest.');
                    }

                    return ['import' => $existing, 'replayed' => true];
                }

                $sourceIdentities = $records->pluck('source_identity');
                $operationIds = $records->pluck('operation_id');
                $fingerprints = $records->pluck('source_fingerprint');
                if (HistoricalRecord::query()->whereIn('source_identity', $sourceIdentities)->orWhereIn('operation_id', $operationIds)->orWhereIn('source_fingerprint', $fingerprints)->exists()) {
                    throw new RuntimeException('A historical source identity, operation ID, or fingerprint already exists with a different manifest.');
                }

                $import = HistoricalRecordImport::query()->create([
                    'source_manifest_hash' => $manifestHash,
                    'source_artifact_hash' => $sourceHash,
                    'record_count' => 40,
                    'recorded_total' => 7295,
                    'imported_by_user_id' => $actor->id,
                    'imported_at' => now(),
                ]);

                foreach ($records as $record) {
                    HistoricalRecord::query()->create($record + ['historical_record_import_id' => $import->id]);
                }

                AuditLog::query()->create([
                    'user_id' => $actor->id,
                    'user_email' => $actor->email,
                    'action' => 'historical_records.imported',
                    'context' => ['historical_record_import_id' => $import->id, 'record_count' => 40, 'recorded_total' => 7295, 'manifest_hash' => $manifestHash, 'source_hash' => $sourceHash, 'reversal_manifest' => $summary['reversal_manifest']],
                    'created_at' => now(),
                ]);

                return ['import' => $import, 'replayed' => false];
            });
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($result['replayed'] ? 'Approved historical-record manifest already imported; replay verified.' : 'Approved historical-record manifest imported.');
        $this->line('Reversal manifest: '.implode(', ', $summary['reversal_manifest']));

        return self::SUCCESS;
    }
}
