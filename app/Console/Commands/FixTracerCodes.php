<?php

namespace App\Console\Commands;

use App\Models\City;
use App\Models\Province;
use App\Models\TracerResponse;
use App\Support\CountryCode;
use App\Support\TracerFieldCodes;
use App\Support\TracerValueParser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Repairs codes that imported files stored as-is:
 * - F5A1/F5A2 that Excel saved as numbers (20000 instead of 020000) are
 *   matched to the master wilayah again, which also fills the work
 *   province/city they failed to resolve to on import.
 * - F5A0 (negara tempat bekerja) becomes "ID" when the work province is in
 *   Indonesia (blanks included), and is cleared when there's nothing to go
 *   on (no work province, or Luar Negeri). A valid code is never touched.
 * - F5E (usaha sudah berizin?) is cleared unless it's 0 (Belum) or 1 (Sudah).
 */
#[Signature('app:fix-tracer-codes {--dry-run : Only report what would change, without saving}')]
#[Description('Re-match F5A1/F5A2 to the master wilayah, set F5A0 to a country code ("ID" for Indonesia) and clear F5E values other than 0/1')]
class FixTracerCodes extends Command
{
    /** @var array<string, int> */
    private array $changes = [];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $provincesByCode = Province::all()->keyBy('code');
        $citiesByCode = City::all()->keyBy('code');

        TracerResponse::query()->with('workProvince')->chunkById(500, function ($responses) use ($dryRun, $provincesByCode, $citiesByCode) {
            foreach ($responses as $response) {
                $this->fixLocation($response, $provincesByCode, $citiesByCode);
                $this->fixCountryCode($response);
                $this->fixF5e($response);

                if ($response->isDirty() && ! $dryRun) {
                    $response->saveQuietly();
                }
            }
        });

        if ($this->changes === []) {
            $this->info('Semua F5A0, F5A1, F5A2 dan F5E sudah berisi kode yang valid.');

            return self::SUCCESS;
        }

        ksort($this->changes);
        $this->table(['Perubahan', 'Jumlah'], collect($this->changes)->map(fn ($n, $k) => [$k, $n])->values()->all());
        $this->info(($dryRun ? 'Uji coba, belum disimpan: ' : 'Diperbarui: ').array_sum($this->changes).' isian.');

        return self::SUCCESS;
    }

    /**
     * @param  Collection<string, Province>  $provincesByCode
     * @param  Collection<string, City>  $citiesByCode
     */
    private function fixLocation(TracerResponse $response, Collection $provincesByCode, Collection $citiesByCode): void
    {
        $province = $this->findByWilayahCode($provincesByCode, $response->f5a1);
        $city = $this->findByWilayahCode($citiesByCode, $response->f5a2);

        if ($province) {
            $this->set($response, 'f5a1', $province->code, summarize: false);
            $this->set($response, 'work_province_id', $province->id, onlyWhenEmpty: true, label: 'Provinsi kerja dikenali dari F5A1');

            if ($response->work_province_id === $province->id) {
                $response->setRelation('workProvince', $province);
            }
        }

        if ($city) {
            $this->set($response, 'f5a2', $city->code, summarize: false);
            $this->set($response, 'work_city_id', $city->id, onlyWhenEmpty: true, label: 'Kota kerja dikenali dari F5A2');
        }

        if ($response->isDirty(['f5a1', 'f5a2'])) {
            $this->tally('F5A1/F5A2: nol di depan dikembalikan (mis. 20000 -> 020000)');
        }
    }

    private function fixCountryCode(TracerResponse $response): void
    {
        if (CountryCode::isValid($response->f5a0)) {
            return;
        }

        $this->set($response, 'f5a0', CountryCode::normalize($response->f5a0, $response->workProvince));
    }

    private function fixF5e(TracerResponse $response): void
    {
        $value = $response->f5e;

        if ($value !== null && ! in_array((int) $value, TracerFieldCodes::F5E_VALUES, true)) {
            $this->set($response, 'f5e', null);
        }
    }

    private function set(TracerResponse $response, string $field, mixed $new, bool $onlyWhenEmpty = false, bool $summarize = true, ?string $label = null): void
    {
        $old = $response->{$field};

        if ($old === $new || ($onlyWhenEmpty && $old !== null)) {
            return;
        }

        $response->{$field} = $new;

        if ($summarize) {
            $this->tally($label ?? strtoupper($field).': '.var_export($old, true).' -> '.var_export($new, true));
        }
    }

    private function tally(string $key): void
    {
        $this->changes[$key] = ($this->changes[$key] ?? 0) + 1;
    }

    /**
     * @template T of Province|City
     *
     * @param  Collection<string, T>  $byCode
     * @return T|null
     */
    private function findByWilayahCode(Collection $byCode, mixed $raw): mixed
    {
        foreach (TracerValueParser::wilayahCodeCandidates($raw) as $code) {
            if ($byCode->has($code)) {
                return $byCode->get($code);
            }
        }

        return null;
    }
}
