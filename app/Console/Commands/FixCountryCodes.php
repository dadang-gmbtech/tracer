<?php

namespace App\Console\Commands;

use App\Models\TracerResponse;
use App\Support\CountryCode;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Repairs F5A0 (negara tempat bekerja) on saved tracer responses: values
 * that aren't a two-letter country code (e.g. 2993 from an imported file)
 * and blanks on responses whose work province is in Indonesia become "ID";
 * a value with nothing to go on (no work province, or Luar Negeri) is
 * cleared. A valid code is never touched.
 */
#[Signature('app:fix-country-codes {--dry-run : Only report what would change, without saving}')]
#[Description('Set F5A0 to a two-letter country code ("ID" for Indonesia) where it holds anything else')]
class FixCountryCodes extends Command
{
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $changes = [];

        TracerResponse::query()->with('workProvince')->chunkById(500, function ($responses) use (&$changes, $dryRun) {
            foreach ($responses as $response) {
                if (CountryCode::isValid($response->f5a0)) {
                    continue;
                }

                $new = CountryCode::normalize($response->f5a0, $response->workProvince);

                if ($new === $response->f5a0) {
                    continue;
                }

                $key = var_export($response->f5a0, true).' -> '.var_export($new, true);
                $changes[$key] = ($changes[$key] ?? 0) + 1;

                if (! $dryRun) {
                    $response->f5a0 = $new;
                    $response->saveQuietly();
                }
            }
        });

        if ($changes === []) {
            $this->info('Semua F5A0 sudah berisi kode negara yang valid.');

            return self::SUCCESS;
        }

        $this->table(['Perubahan F5A0', 'Jumlah'], collect($changes)->map(fn ($n, $k) => [$k, $n])->values()->all());
        $this->info(($dryRun ? 'Uji coba, belum disimpan: ' : 'Diperbarui: ').array_sum($changes).' data tracer.');

        return self::SUCCESS;
    }
}
