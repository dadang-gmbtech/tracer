<?php

namespace App\Support;

use App\Models\Province;

/**
 * F5A0 (negara tempat bekerja) holds a two-letter country code, "ID" for
 * Indonesia. Imported files have carried other values there (e.g. 2993);
 * those are replaced by what the work province says.
 */
class CountryCode
{
    public const INDONESIA = 'ID';

    public static function normalize(mixed $raw, ?Province $workProvince): ?string
    {
        $code = strtoupper(trim((string) $raw));

        if (self::isValid($code)) {
            return $code;
        }

        // Any province but "Luar Negeri" is in Indonesia; abroad, the country is unknown.
        if ($workProvince && ! ProvinceCentroids::isLuarNegeri($workProvince->name)) {
            return self::INDONESIA;
        }

        return null;
    }

    public static function isValid(?string $code): bool
    {
        return $code !== null && preg_match('/^[A-Z]{2}$/', $code) === 1;
    }
}
