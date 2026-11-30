<?php
declare(strict_types=1);

namespace Cis\Identity;

/**
 * Pilot stand-in for an ABIS. Synthetic people carry a template reference instead of real
 * fingerprints, so two records with the same reference are treated as a 99% match.
 */
final class SimulatedBiometricMatcher implements BiometricMatcher
{
    public function clusters(\PDO $identity): array
    {
        $rows = $identity->query(
            "SELECT biometric_ref, array_to_json(array_agg(id ORDER BY id)) AS ids
             FROM persons
             WHERE biometric_ref IS NOT NULL AND status <> 'merged'
             GROUP BY biometric_ref HAVING count(*) > 1"
        )->fetchAll();
        return array_map(fn ($r) => ['ids' => json_decode($r['ids'], true), 'score' => 99], $rows);
    }
}
