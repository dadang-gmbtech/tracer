<?php

namespace App\Console\Commands;

use App\Models\TracerResponse;
use App\Support\CountryCode;
use App\Support\TracerFieldCodes;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Repairs codes that imported files stored as-is (e.g. 2993):
 * - F5A0 (negara tempat bekerja) becomes "ID" when the work province is in
 *   Indonesia (blanks included), and is cleared when there's nothing to go
 *   on (no work province, or Luar Negeri). A valid code is never touched.
 * - F5E (usaha sudah berizin?) is cleared unless it's 0 (Belum) or 1 (Sudah).
 */
#[Signature('app:fix-tracer-codes {--dry-run : Only report what would change, without saving}')]
#[Description('Set F5A0 to a two-letter country code ("ID" for Indonesia) and clear F5E values other than 0/1')]
class FixTracerCodes extends Command
{
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $changes = [];

        TracerResponse::query()->with('workProvince')->chunkById(500, function ($responses) use (&$changes, $dryRun) {
            foreach ($responses as $response) {
                $fixes = array_filter([
                    'f5a0' => $this->fixedCountryCode($response),
                    'f5e' => $this->fixedF5e($response),
                ], fn ($fix) => $fix !== false);

                foreach ($fixes as $field => $new) {
                    $key = strtoupper($field).': '.var_export($response->{$field}, true).' -> '.var_export($new, true);
                    $changes[$key] = ($changes[$key] ?? 0) + 1;
                    $response->{$field} = $new;
                }

                if ($fixes !== [] && ! $dryRun) {
                    $response->saveQuietly();
                }
            }
        });

        if ($changes === []) {
            $this->info('Semua F5A0 dan F5E sudah berisi kode yang valid.');

            return self::SUCCESS;
        }

        ksort($changes);
        $this->table(['Perubahan', 'Jumlah'], collect($changes)->map(fn ($n, $k) => [$k, $n])->values()->all());
        $this->info(($dryRun ? 'Uji coba, belum disimpan: ' : 'Diperbarui: ').array_sum($changes).' isian.');

        return self::SUCCESS;
    }

    /** The corrected F5A0, or false when it needs no change. */
    private function fixedCountryCode(TracerResponse $response): string|null|false
    {
        if (CountryCode::isValid($response->f5a0)) {
            return false;
        }

        $new = CountryCode::normalize($response->f5a0, $response->workProvince);

        return $new === $response->f5a0 ? false : $new;
    }

    /** Null when F5E holds anything but Belum/Sudah, or false when it needs no change. */
    private function fixedF5e(TracerResponse $response): null|false
    {
        $value = $response->f5e;

        return $value === null || in_array((int) $value, TracerFieldCodes::F5E_VALUES, true) ? false : null;
    }
}
