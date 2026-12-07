<?php

namespace Tests\Support\Api;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;

/** Returns a document-text shaped body far above any size cap. Multi-byte on purpose (UTF-8 boundary). */
class BigTextHandler implements CapabilityHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        return ['data' => [
            'pages' => [['page' => 1, 'text' => str_repeat('Příliš žluťoučký kůň. ', 400)], ['page' => 2, 'text' => str_repeat('ďábelské ódy ', 400)]],
            'pages_read' => 2, 'pages_total' => 2, 'complete' => true, 'language' => 'cs',
        ]];
    }
}
