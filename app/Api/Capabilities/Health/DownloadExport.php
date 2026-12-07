<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Medical\Export\Filename;
use App\Medical\Export\JsonFormat;
use App\Medical\Export\MarkdownFormat;
use App\Models\User;

/** The export as a json or md file (non-cacheable attachment named by scope and date). Generated in memory, nothing is stored. */
class DownloadExport extends ExportHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        $format = ($input['format'] ?? 'json') === 'md' ? 'md' : 'json';
        [$viewer, $subject, $options] = $this->prepare($user, $input, $format);
        $model = $this->exporter->build($viewer, $subject, $options);
        $body = $format === 'md' ? MarkdownFormat::render($model) : JsonFormat::render($model);

        return new ApiFile('', '', $format === 'md' ? MarkdownFormat::CONTENT_TYPE : JsonFormat::CONTENT_TYPE, Filename::name($options['scope'] === 'specialty' ? (string) $options['specialty'] : 'all', $format), $body);
    }
}
