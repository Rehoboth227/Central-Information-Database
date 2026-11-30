<?php
declare(strict_types=1);

namespace Cis\Seed;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Builds a fictitious population in households, then writes the files that
 * NIMC and the banks (BVN) would hand over at migration time.
 *
 * Deliberate problems are injected so step 2 (import) can be tested and scored:
 *  - BVN records that disagree with NIMC (misspelt names, swapped names, wrong date of birth, other phone)
 *  - people registered twice under two NINs, sometimes in another territory
 * Every injected problem is listed in ground_truth.csv.
 */
final class PopulationGenerator
{
    private Randomizer $rng;
    /** @var array<string,true> */
    private array $usedNins = [];
    /** @var array<string,true> */
    private array $usedBvns = [];
    private int $bioCounter = 0;
    private \DateTimeImmutable $today;

    /** @var array<string,list<array>> */
    public array $people = [];
    /** @var array<string,list<array>> */
    public array $bvn = [];
    /** @var list<array> */
    public array $truth = [];

    public function __construct(int $seed = 2026, string $today = '2026-11-30')
    {
        $this->rng = new Randomizer(new Mt19937($seed));
        $this->today = new \DateTimeImmutable($today);
    }

    /** @param array<string,int> $perTerritory */
    public function generate(array $perTerritory): void
    {
        foreach ($perTerritory as $territory => $count) {
            $this->people[$territory] = [];
            while (count($this->people[$territory]) < $count) {
                foreach ($this->household($territory) as $person) {
                    if (count($this->people[$territory]) < $count) {
                        $this->people[$territory][] = $person;
                    }
                }
            }
        }
        $this->injectDuplicates();
        foreach (array_keys($perTerritory) as $territory) {
            $this->bvn[$territory] = $this->bvnRecords($territory);
        }
    }

    /** @return list<array> one family sharing an address */
    private function household(string $territory): array
    {
        $geo = Geography::TERRITORIES[$territory];
        $tradition = $this->weighted($geo['mix']);
        $lastName = $this->pick(Names::LAST[$tradition]);
        $address = [
            'state' => $geo['state'],
            'lga' => $this->pick($geo['lgas']),
            'street' => $this->rng->getInt(1, 120) . ' ' . $this->pick(Geography::STREETS),
        ];

        $members = [];
        $roll = $this->rng->getInt(1, 100);
        if ($roll <= 22) {
            // One adult living alone: young adults, widows and widowers, older people.
            $age = $this->weighted(['18-29' => 45, '30-44' => 25, '45-59' => 15, '60-84' => 15]);
            [$lo, $hi] = array_map('intval', explode('-', (string) $age));
            $members[] = $this->person($territory, $tradition, $lastName, $this->pick(['M', 'F']), $lo, $hi, $address);
            return $members;
        }
        // A couple: ages weighted towards younger families, wife usually 0-8 years younger.
        $band = $this->weighted(['24-34' => 40, '35-44' => 30, '45-54' => 18, '55-72' => 12]);
        [$lo, $hi] = array_map('intval', explode('-', (string) $band));
        $father = $this->person($territory, $tradition, $lastName, 'M', $lo, $hi, $address);
        $gap = $this->rng->getInt(0, 8);
        $motherAge = max(20, $this->age($father) - $gap);
        $mother = $this->person($territory, $tradition, $lastName, 'F', $motherAge, $motherAge, $address);
        $members[] = $father;
        $members[] = $mother;
        $youngestParent = min($this->age($father), $this->age($mother));
        // Children still at home are 0-17; 19, not 18, because birthdays fall anywhere in the year.
        $maxChildAge = max(0, min(17, $youngestParent - 19));
        $children = $youngestParent > 50 ? $this->weighted([0 => 60, 1 => 25, 2 => 15]) : $this->weighted([0 => 10, 1 => 16, 2 => 24, 3 => 22, 4 => 15, 5 => 9, 6 => 4]);
        for ($i = 0; $i < $children; $i++) {
            $child = $this->person($territory, $tradition, $lastName, $this->pick(['M', 'F']), 0, $maxChildAge, $address);
            $child['father_nin'] = $father['nin'];
            $child['mother_nin'] = $mother['nin'];
            $members[] = $child;
        }
        return $members;
    }

    private function person(string $territory, string $tradition, string $lastName, string $sex, int $minAge, int $maxAge, array $address): array
    {
        $age = $this->rng->getInt($minAge, max($minAge, $maxAge));
        $dob = $this->today->modify("-{$age} years")->modify('-' . $this->rng->getInt(0, 364) . ' days');
        $adult = $age >= 18;
        $first = $this->pick(Names::FIRST[$tradition][$sex]);
        $middle = $this->rng->getInt(1, 100) <= 70 ? $this->pick(Names::FIRST[$tradition][$sex]) : '';
        if ($middle === $first) {
            $middle = '';
        }
        $bornHere = $this->rng->getInt(1, 100) <= ($territory === 'fct' ? 35 : 70);

        return [
            'nin' => $this->newNin(),
            'first_name' => $first,
            'middle_name' => $middle,
            'last_name' => $lastName,
            'date_of_birth' => $dob->format('Y-m-d'),
            'sex' => $sex,
            'birth_state' => $bornHere ? Geography::TERRITORIES[$territory]['state'] : $this->pick(['Oyo', 'Ogun', 'Kano', 'Kaduna', 'Enugu', 'Anambra', 'Benue', 'Edo', 'Rivers', 'Kwara', 'Ondo', 'Imo']),
            'state' => $address['state'],
            'lga' => $address['lga'],
            'street' => $address['street'],
            'phone' => $adult || $age >= 15 ? $this->phone() : '',
            'email' => $adult && $this->rng->getInt(1, 100) <= 35 ? strtolower($first . '.' . preg_replace('/[^a-z]/i', '', $lastName)) . $this->rng->getInt(1, 99) . '@example.ng' : '',
            'father_nin' => '',
            'mother_nin' => '',
            // Fingerprints are not reliable under 5, so young children get none (as in practice).
            'biometric_ref' => $age >= 5 ? sprintf('BIO-%08d', ++$this->bioCounter) : '',
            'territory' => $territory,
            // Health and sensitive attributes travel with the person, written to separate files.
            'blood_group' => $this->weighted(['O+' => 50, 'A+' => 21, 'B+' => 20, 'AB+' => 3, 'O-' => 3, 'A-' => 1, 'B-' => 1, 'AB-' => 1]),
            'genotype' => $this->weighted(['AA' => 74, 'AS' => 23, 'AC' => 1, 'SS' => 1, 'SC' => 1]),
            'religion' => $adult && $this->rng->getInt(1, 100) <= 60 ? $this->religion($tradition) : '',
            'religion_in_stats' => $this->rng->getInt(1, 100) <= 70 ? '1' : '0',
            'income_bracket' => $adult ? $this->weighted(['BELOW_50K' => 38, '50K_150K' => 30, '150K_500K' => 20, '500K_1_5M' => 9, 'ABOVE_1_5M' => 3]) : '',
        ];
    }

    /** About 1.5% of adults with fingerprints get a second NIMC record under another NIN. */
    private function injectDuplicates(): void
    {
        $territories = array_keys($this->people);
        foreach ($territories as $territory) {
            foreach ($this->people[$territory] as $original) {
                if (isset($original['duplicate_of']) || $original['biometric_ref'] === '' || $this->age($original) < 18 || $this->rng->getInt(1, 1000) > 15) {
                    continue;
                }
                $copy = $original;
                $copy['nin'] = $this->newNin();
                $variant = $this->pick(['drop_middle', 'misspell_first', 'moved_lga', 'other_territory']);
                switch ($variant) {
                    case 'drop_middle':
                        $copy['middle_name'] = '';
                        break;
                    case 'misspell_first':
                        $copy['first_name'] = $this->misspell($copy['first_name']);
                        break;
                    case 'moved_lga':
                        $copy['lga'] = $this->pick(Geography::TERRITORIES[$territory]['lgas']);
                        break;
                    case 'other_territory':
                        $target = $this->pick(array_values(array_diff($territories, [$territory])) ?: [$territory]);
                        $copy['territory'] = $target;
                        $copy['state'] = Geography::TERRITORIES[$target]['state'];
                        $copy['lga'] = $this->pick(Geography::TERRITORIES[$target]['lgas']);
                        break;
                }
                $copy['duplicate_of'] = $original['nin'];
                $this->people[$copy['territory']][] = $copy;
                $this->truth[] = ['kind' => 'DUPLICATE', 'nin' => $copy['nin'], 'related_nin' => $original['nin'], 'field' => '', 'detail' => $variant];
            }
        }
    }

    /** Bank customers' BVN records. About 5% disagree with NIMC on one field. */
    private function bvnRecords(string $territory): array
    {
        $rows = [];
        foreach ($this->people[$territory] as $p) {
            if (isset($p['duplicate_of']) || $this->age($p) < 18 || $this->rng->getInt(1, 100) > Geography::TERRITORIES[$territory]['banked']) {
                continue;
            }
            $row = [
                'bvn' => $this->newBvn(),
                'nin' => $p['nin'],
                'first_name' => $p['first_name'],
                'middle_name' => $p['middle_name'],
                'last_name' => $p['last_name'],
                'date_of_birth' => $p['date_of_birth'],
                'phone' => $p['phone'],
                'bank' => $this->pick(['Access', 'First Bank', 'GTBank', 'UBA', 'Zenith', 'Fidelity', 'Wema', 'Sterling', 'Opay', 'Moniepoint']),
            ];
            if ($this->rng->getInt(1, 100) <= 5) {
                $kind = $this->pick(['misspelt_name', 'swapped_names', 'wrong_dob', 'other_phone']);
                $field = match ($kind) {
                    'misspelt_name' => 'last_name',
                    'swapped_names' => 'first_name',
                    'wrong_dob' => 'date_of_birth',
                    'other_phone' => 'phone',
                };
                match ($kind) {
                    'misspelt_name' => $row['last_name'] = $this->misspell($row['last_name']),
                    'swapped_names' => [$row['first_name'], $row['last_name']] = [$row['last_name'], $row['first_name']],
                    'wrong_dob' => $row['date_of_birth'] = $this->shiftDate($row['date_of_birth']),
                    'other_phone' => $row['phone'] = $this->phone(),
                };
                // Only count it if something really changed (swapping the two m's of "Mohammed",
                // or the names of "Garba Garba", leaves the record identical).
                if ($row['first_name'] !== $p['first_name'] || $row['last_name'] !== $p['last_name']
                    || $row['date_of_birth'] !== $p['date_of_birth'] || $row['phone'] !== $p['phone']) {
                    $this->truth[] = ['kind' => 'BVN_MISMATCH', 'nin' => $p['nin'], 'related_nin' => '', 'field' => $field, 'detail' => $kind];
                }
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /** Writes the extracts. Returns the manifest (counts and SHA-256 of every file). */
    public function write(string $dir): array
    {
        $files = [];
        foreach ($this->people as $territory => $people) {
            $base = "{$dir}/{$territory}";
            if (!is_dir($base)) {
                mkdir($base, 0750, true);
            }
            $files["{$territory}/nimc.csv"] = $this->csv("{$base}/nimc.csv", $people,
                ['nin', 'first_name', 'middle_name', 'last_name', 'date_of_birth', 'sex', 'birth_state', 'state', 'lga', 'street', 'phone', 'email', 'father_nin', 'mother_nin', 'biometric_ref']);
            $files["{$territory}/bvn.csv"] = $this->csv("{$base}/bvn.csv", $this->bvn[$territory],
                ['bvn', 'nin', 'first_name', 'middle_name', 'last_name', 'date_of_birth', 'phone', 'bank']);
            $original = array_values(array_filter($people, fn ($p) => !isset($p['duplicate_of'])));
            $files["{$territory}/health.csv"] = $this->csv("{$base}/health.csv", $original, ['nin', 'blood_group', 'genotype']);
            $files["{$territory}/sensitive.csv"] = $this->csv("{$base}/sensitive.csv", $original, ['nin', 'religion', 'religion_in_stats', 'income_bracket']);
        }
        $files['ground_truth.csv'] = $this->csv("{$dir}/ground_truth.csv", $this->truth, ['kind', 'nin', 'related_nin', 'field', 'detail']);

        $manifest = [
            'dataset' => 'synthetic-pilot',
            'notice' => 'All people in these files are fictitious.',
            'people' => array_map('count', $this->people),
            'bvn_records' => array_map('count', $this->bvn),
            'injected' => array_count_values(array_column($this->truth, 'kind')),
            'files' => $files,
        ];
        file_put_contents("{$dir}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        return $manifest;
    }

    private function csv(string $path, array $rows, array $columns): string
    {
        $fh = fopen($path, 'wb');
        fputcsv($fh, $columns, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($fh, array_map(fn ($c) => $row[$c] ?? '', $columns), ',', '"', '');
        }
        fclose($fh);
        return hash_file('sha256', $path);
    }

    private function newNin(): string
    {
        do {
            $nin = (string) $this->rng->getInt(1, 9) . str_pad((string) $this->rng->getInt(0, 9_999_999_999), 10, '0', STR_PAD_LEFT);
        } while (isset($this->usedNins[$nin]));
        $this->usedNins[$nin] = true;
        return $nin;
    }

    private function newBvn(): string
    {
        do {
            $bvn = '22' . str_pad((string) $this->rng->getInt(0, 999_999_999), 9, '0', STR_PAD_LEFT);
        } while (isset($this->usedBvns[$bvn]));
        $this->usedBvns[$bvn] = true;
        return $bvn;
    }

    private function phone(): string
    {
        return '+234' . $this->pick(['803', '806', '813', '816', '703', '706', '802', '808', '812', '701', '805', '807', '815', '905', '809', '817', '909']) . str_pad((string) $this->rng->getInt(0, 9_999_999), 7, '0', STR_PAD_LEFT);
    }

    private function religion(string $tradition): string
    {
        return match ($tradition) {
            'hausa' => $this->weighted(['ISLAM' => 90, 'CHRISTIANITY' => 8, 'TRADITIONAL' => 1, 'OTHER' => 1]),
            'igbo' => $this->weighted(['CHRISTIANITY' => 93, 'TRADITIONAL' => 4, 'ISLAM' => 1, 'NONE' => 2]),
            'yoruba' => $this->weighted(['CHRISTIANITY' => 50, 'ISLAM' => 45, 'TRADITIONAL' => 3, 'NONE' => 2]),
            default => $this->weighted(['CHRISTIANITY' => 75, 'ISLAM' => 15, 'TRADITIONAL' => 6, 'OTHER' => 4]),
        };
    }

    private function misspell(string $name): string
    {
        $i = $this->rng->getInt(1, max(1, strlen($name) - 2));
        return substr($name, 0, $i) . ($name[$i + 1] ?? '') . $name[$i] . substr($name, $i + 2);
    }

    private function shiftDate(string $date): string
    {
        $d = new \DateTimeImmutable($date);
        // Either a few days off, or day and month swapped (a common data-entry error).
        if ((int) $d->format('d') <= 12 && $d->format('d') !== $d->format('m') && $this->rng->getInt(0, 1) === 1) {
            return $d->format('Y') . '-' . $d->format('d') . '-' . $d->format('m');
        }
        return $d->modify('+' . $this->rng->getInt(1, 3) . ' days')->format('Y-m-d');
    }

    private function age(array $p): int
    {
        return (new \DateTimeImmutable($p['date_of_birth']))->diff($this->today)->y;
    }

    private function pick(array $items): mixed
    {
        return $items[$this->rng->getInt(0, count($items) - 1)];
    }

    /** @param array<string|int,int> $weights */
    private function weighted(array $weights): string|int
    {
        $roll = $this->rng->getInt(1, array_sum($weights));
        foreach ($weights as $value => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $value;
            }
        }
        return array_key_last($weights);
    }
}
