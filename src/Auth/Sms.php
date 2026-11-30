<?php
declare(strict_types=1);

namespace Cis\Auth;

use Cis\Core\Database;

/**
 * SMS gateway. Pilot: messages go to the sms_outbox table and can be read on /dev/sms.
 * Production: replace send() with a call to a licensed Nigerian SMS aggregator.
 */
final class Sms
{
    public static function send(string $phone, string $body): void
    {
        Database::get('identity')->prepare('INSERT INTO sms_outbox (phone, body) VALUES (?, ?)')->execute([$phone, $body]);
    }

    public static function mask(string $phone): string
    {
        return strlen($phone) > 7 ? substr($phone, 0, 7) . str_repeat('•', strlen($phone) - 10) . substr($phone, -3) : '•••';
    }
}
