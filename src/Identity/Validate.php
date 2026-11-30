<?php
declare(strict_types=1);

namespace Cis\Identity;

/** Field checks shared by imports and enrolment. Each returns null when valid, else the reason. */
final class Validate
{
    public static function nin(string $v): ?string
    {
        return preg_match('/^[1-9][0-9]{10}$/', $v) ? null : 'NIN must be 11 digits and not start with 0';
    }

    public static function name(string $v, bool $required = true): ?string
    {
        if ($v === '') {
            return $required ? 'name is required' : null;
        }
        return preg_match("/^[\\p{L}][\\p{L}' .-]{0,59}$/u", $v) ? null : 'name has characters that are not allowed';
    }

    public static function date(string $v): ?string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v) {
            return 'date must be YYYY-MM-DD';
        }
        if ($d > new \DateTimeImmutable('today') || $d < new \DateTimeImmutable('1900-01-01')) {
            return 'date is out of range';
        }
        return null;
    }

    public static function sex(string $v): ?string
    {
        return in_array($v, ['M', 'F'], true) ? null : 'sex must be M or F';
    }

    public static function phone(string $v): ?string
    {
        return $v === '' || preg_match('/^\+234[0-9]{10}$/', $v) ? null : 'phone must look like +2348031234567';
    }

    /** Normalised form used for comparing names: upper case, letters only. */
    public static function normaliseName(string $v): string
    {
        return preg_replace('/[^A-Z]/', '', strtoupper($v)) ?? '';
    }
}
