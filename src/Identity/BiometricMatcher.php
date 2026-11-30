<?php
declare(strict_types=1);

namespace Cis\Identity;

/**
 * The interface a real Automated Biometric Identification System (ABIS) would implement.
 * Production: an ABIS that compares ISO/IEC 19794 / 39794 fingerprint and face templates 1:N.
 */
interface BiometricMatcher
{
    /**
     * Groups of person ids whose biometrics match each other.
     * @return list<array{ids:list<string>, score:int}>
     */
    public function clusters(\PDO $identity): array;
}
