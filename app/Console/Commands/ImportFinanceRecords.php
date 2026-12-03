<?php

namespace App\Console\Commands;

use App\Services\FinanceRecordImport;
use Illuminate\Console\Command;
use Webkul\Security\Models\User;

class ImportFinanceRecords extends Command
{
    protected $signature = 'v2:import-finance-records {--actor= : Existing actor email} {--company= : Exact destination company name} {--project= : Exact destination project name} {--sha256= : Expected SHA256 of the payload} {--payload-file= : Local private payload file} {--payload-stdin : Read a base64 payload from standard input} {--renumber-po-on-conflict : Allocate a new PO number when the source number is already used} {--apply : Commit the import; otherwise roll back the rehearsal}';

    protected $description = 'Import one approved service Work Order and linked confirmed PO atomically without business side effects';

    public function handle(FinanceRecordImport $importer): int
    {
        if ((bool) $this->option('payload-file') === (bool) $this->option('payload-stdin')) {
            $this->error('Choose exactly one private payload input.');

            return self::FAILURE;
        }
        $json = $this->option('payload-file') ? file_get_contents($this->option('payload-file')) : base64_decode(stream_get_contents(STDIN), true);
        if (! is_string($json) || ! preg_match('/^[a-f0-9]{64}$/', (string) $this->option('sha256')) || ! hash_equals($this->option('sha256'), hash('sha256', $json))) {
            $this->error('Missing or mismatched private import payload.');

            return self::FAILURE;
        }
        $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $actor = User::where('email', $this->option('actor'))->where('is_active', true)->firstOrFail();
        $result = $importer->run($payload, $actor, (string) $this->option('company'), (string) $this->option('project'), ! $this->option('apply'), (bool) $this->option('renumber-po-on-conflict'));
        $this->info(json_encode($result, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
