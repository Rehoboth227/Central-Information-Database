<?php
declare(strict_types=1);

namespace Cis\Identity;

use Cis\Core\CanonicalJson;

/** The fingerprint of a person's identity record. Any change to these fields changes it. */
final class RecordHash
{
    public const FIELDS = [
        'nin', 'first_name', 'middle_name', 'last_name', 'date_of_birth', 'sex', 'birth_state',
        'phone', 'email', 'father_nin', 'mother_nin', 'biometric_ref', 'status', 'merged_into',
    ];

    public static function person(array $person): string
    {
        $fields = [];
        foreach (self::FIELDS as $f) {
            $v = $person[$f] ?? null;
            $fields[$f] = $v === '' || $v === null ? null : trim((string) $v);
        }
        return CanonicalJson::hash($fields);
    }
}
