<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\TvsiirMatchImporter;

class ImportMatches extends Command
{
    protected $signature = 'footlive:import-matches';

    protected $description = 'Import football matches from Tvsiir';

    public function handle(TvsiirMatchImporter $importer): int
    {
        $this->info('Importing matches from Tvsiir...');

        $result = $importer->import();

        $this->info('Found: ' . $result['found']);
        $this->info('Imported: ' . $result['imported']);
        $this->info('Updated: ' . $result['updated']);
        $this->info('Skipped: ' . $result['skipped']);
        $this->info('Deleted: ' . $result['deleted']);

        foreach ($result['errors'] as $error) {
            $this->error($error);
        }

        $this->info('Import completed.');

        return self::SUCCESS;
    }
}