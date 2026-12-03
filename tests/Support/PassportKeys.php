<?php

namespace Tests\Support;

use RuntimeException;

/** Throwaway RSA pair for the test suite (never committed: storage/framework/testing/passport is gitignored). */
final class PassportKeys
{
    public static function directory(): string
    {
        return dirname(__DIR__, 2).'/storage/framework/testing/passport';
    }

    public static function ensure(): string
    {
        $dir = self::directory();
        $private = $dir.'/oauth-private.key';
        $public = $dir.'/oauth-public.key';

        if (is_file($private) && is_file($public)) {
            // League refuses a key file that is not 0600/0660, the public one included.
            chmod($private, 0600);
            chmod($public, 0600);

            return $dir;
        }
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('Cannot create the test key directory.');
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false || ! openssl_pkey_export($key, $pem)) {
            throw new RuntimeException('Cannot generate the test signing key.');
        }
        $details = openssl_pkey_get_details($key);

        file_put_contents($private, $pem);
        file_put_contents($public, $details['key']);
        chmod($private, 0600);
        chmod($public, 0600);

        return $dir;
    }
}
