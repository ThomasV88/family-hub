<?php

namespace App\Console\Commands;

use App\Api\OpenApi\Exporter;
use Illuminate\Console\Command;

class ExportOpenApi extends Command
{
    protected $signature = 'api:openapi {--check : Do not write, exit 1 when docs/api/openapi.json differs from the registry}';

    protected $description = 'Generate the OpenAPI description of the API from the capability registry';

    public const FILE = 'docs/api/openapi.json';

    public function handle(Exporter $exporter): int
    {
        $path = base_path(self::FILE);
        $json = $exporter->json();

        if (! $this->option('check')) {
            @mkdir(dirname($path), 0755, true);
            file_put_contents($path, $json);
            $this->info(self::FILE.' written ('.count(json_decode($json, true)['paths']).' paths).');

            return self::SUCCESS;
        }

        $current = is_file($path) ? (string) file_get_contents($path) : null;
        if ($current === $json) {
            $this->info(self::FILE.' is up to date.');

            return self::SUCCESS;
        }
        $this->error(self::FILE.' is '.($current === null ? 'missing' : 'out of date').'. Run: php artisan api:openapi');
        if ($current !== null) {
            $old = array_values(array_filter(preg_split('/\R/', $current) ?: []));
            $new = array_values(array_filter(preg_split('/\R/', $json) ?: []));
            $this->line('Lines only in the committed file: '.count(array_diff($old, $new)).', only in the registry: '.count(array_diff($new, $old)).'.');
            foreach (array_slice(array_diff($new, $old), 0, 5) as $line) {
                $this->line('  + '.trim($line));
            }
        }

        return self::FAILURE;
    }
}
