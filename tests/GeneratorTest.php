<?php
declare(strict_types=1);

use Cis\Seed\PopulationGenerator;

$make = function (int $seed = 99): PopulationGenerator {
    $g = new PopulationGenerator($seed);
    $g->generate(['lagos' => 800, 'osun' => 800, 'fct' => 800]);
    return $g;
};
$g = $make();
$everyone = array_merge(...array_values($g->people));
$byNin = array_column($everyone, null, 'nin');

return [
    'same seed gives the same people' => function () use ($g, $make) {
        check($make()->people === $g->people, 'output differs between runs');
    },
    'every NIN is unique and 11 digits' => function () use ($everyone, $byNin) {
        check(count($byNin) === count($everyone), 'duplicate NIN generated');
        foreach ($everyone as $p) {
            check((bool) preg_match('/^[1-9][0-9]{10}$/', $p['nin']), "bad NIN {$p['nin']}");
        }
    },
    'every child links to parents who exist and are at least 18 years older' => function () use ($everyone, $byNin) {
        foreach ($everyone as $p) {
            if ($p['father_nin'] === '') {
                continue;
            }
            foreach (['father_nin', 'mother_nin'] as $k) {
                $parent = $byNin[$p[$k]] ?? null;
                check($parent !== null, "missing parent for {$p['nin']}");
                $gap = (new DateTime($parent['date_of_birth']))->diff(new DateTime($p['date_of_birth']))->y;
                check($gap >= 18, "parent only {$gap} years older");
            }
        }
    },
    'every injected duplicate shares fingerprints with its original' => function () use ($g, $byNin) {
        foreach ($g->truth as $t) {
            if ($t['kind'] === 'DUPLICATE') {
                check($byNin[$t['nin']]['biometric_ref'] === $byNin[$t['related_nin']]['biometric_ref'], 'biometric mismatch');
            }
        }
    },
    'every injected BVN mismatch really differs from NIMC' => function () use ($g, $byNin) {
        $bvn = array_column(array_merge(...array_values($g->bvn)), null, 'nin');
        $mismatches = 0;
        foreach ($g->truth as $t) {
            if ($t['kind'] !== 'BVN_MISMATCH') {
                continue;
            }
            $mismatches++;
            $nimc = $byNin[$t['nin']];
            $differs = false;
            foreach (['first_name', 'last_name', 'date_of_birth', 'phone'] as $f) {
                $differs = $differs || $nimc[$f] !== $bvn[$t['nin']][$f];
            }
            check($differs || $t['detail'] === 'swapped_names' && $nimc['first_name'] === $nimc['last_name'], "no visible difference for {$t['nin']}");
        }
        check($mismatches > 0, 'no mismatches injected');
    },
    'BVN records exist only for adults' => function () use ($g, $byNin) {
        foreach (array_merge(...array_values($g->bvn)) as $row) {
            $age = (new DateTime($byNin[$row['nin']]['date_of_birth']))->diff(new DateTime('2026-11-30'))->y;
            check($age >= 18, 'minor has a BVN');
        }
    },
];
