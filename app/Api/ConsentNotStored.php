<?php

namespace App\Api;

use RuntimeException;

/** Internal: the consent action stored nothing, so the audit row written before it is rolled back. */
final class ConsentNotStored extends RuntimeException {}
