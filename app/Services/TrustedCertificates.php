<?php

namespace App\Services;

/**
 * Some government sites (BDDK) send their certificate without the intermediate that signed it.
 * Browsers fetch the missing intermediate; cURL does not. The intermediates in resources/certs
 * are added to the system's root list, so these sites verify while every chain still has to end in a trusted root.
 */
class TrustedCertificates
{
    /**
     * The CA file to verify with, or true for cURL's own default when no root list is found.
     */
    public static function bundle(): string|bool
    {
        $roots = self::rootsFile();
        $intermediates = glob(resource_path('certs/*.pem')) ?: [];

        if ($roots === null || $intermediates === []) {
            return true;
        }

        $bundle = storage_path('app/ca-bundle.pem');
        $newest = max(array_map(filemtime(...), [$roots, ...$intermediates]));

        if (! is_file($bundle) || filemtime($bundle) < $newest) {
            $contents = file_get_contents($roots)."\n".implode("\n", array_map(file_get_contents(...), $intermediates));
            // Written whole and renamed, so a run reading it at the same time never sees half a file.
            file_put_contents($bundle.'.tmp', $contents);
            rename($bundle.'.tmp', $bundle);
        }

        return $bundle;
    }

    private static function rootsFile(): ?string
    {
        foreach ([ini_get('curl.cainfo'), ini_get('openssl.cafile'), openssl_get_cert_locations()['default_cert_file'] ?? null] as $path) {
            if (is_string($path) && $path !== '' && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }
}
