<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\MePractice\ImportPreparedInventory;
use App\Services\MePractice\PreparedInventory;
use Illuminate\Console\Command;
use Throwable;

class ImportMeExamsCommand extends Command
{
    protected $signature = 'me-exams:import {directory? : Prepared private inventory directory}
        {--manifest= : Approved manifest JSON path}
        {--relationships= : Approved relationships JSON path}
        {--inventory-sha256= : Pinned prepared inventory SHA256}
        {--batch= : Explicit immutable batch name}
        {--apply : Apply writes; otherwise dry-run}
        {--unpublish : Non-destructively unpublish only the named batch}
        {--report= : Explicit JSON path in the private me_practice reports directory}';

    protected $description = 'Verify/import private ME term 1 originals, or unpublish one batch (dry-run by default)';

    public function handle(PreparedInventory $prepared, ImportPreparedInventory $importer): int
    {
        try {
            $apply = (bool) $this->option('apply');
            $batch = (string) $this->option('batch');
            if (($apply || $this->option('unpublish')) && ! preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_.-]{0,99}\z/', $batch)) {
                throw new \RuntimeException('--batch is required for apply/unpublish.');
            }
            if ($apply && ! app()->environment(['local', 'testing', 'staging'])) {
                throw new \RuntimeException('Writes are permitted only in local, testing or staging; production is forbidden.');
            }
            $report = $apply ? $importer->reportPath((string) $this->option('report')) : null;
            if ($this->option('unpublish')) {
                $result = $importer->unpublish($batch, $apply, $report);
            } else {
                foreach (['manifest', 'relationships', 'inventory-sha256'] as $option) {
                    if (! $this->option($option)) {
                        throw new \RuntimeException('--'.$option.' is required.');
                    }
                }
                if (! $this->argument('directory')) {
                    throw new \RuntimeException('A prepared inventory directory is required.');
                }
                $inventory = $prepared->verify((string) $this->argument('directory'), (string) $this->option('manifest'), (string) $this->option('relationships'), (string) $this->option('inventory-sha256'));
                $result = $importer->run($inventory, $batch, $apply, $report);
            }
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }
}
