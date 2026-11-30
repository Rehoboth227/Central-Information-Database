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
        Database::get('identity')->prepare('INSERT INTO sms_outbox (phone, body) VALUES (?, ?)')->execute([$phone, self::gsm7($body)]);
    }

    /**
     * Converts text to the GSM-7 alphabet every basic phone can show. Tone marks, dotted letters and
     * hooked letters (Yoruba, Igbo, Hausa) would otherwise force Unicode, which halves the length of
     * an SMS or USSD screen and does not display on some older phones.
     */
    public static function gsm7(string $text): string
    {
        $text = strtr($text, ['ɓ' => 'b', 'Ɓ' => 'B', 'ɗ' => 'd', 'Ɗ' => 'D', 'ƙ' => 'k', 'Ƙ' => 'K', 'ƴ' => 'y', 'Ƴ' => 'Y',
            '₦' => 'N', '–' => '-', '—' => '-', '‘' => "'", '’' => "'", '“' => '"', '”' => '"', '…' => '...', '·' => '-', '•' => '*']);
        $decomposed = \Normalizer::normalize($text, \Normalizer::FORM_D);
        return (string) preg_replace('/\p{Mn}+/u', '', $decomposed === false ? $text : $decomposed);
    }

    public static function mask(string $phone): string
    {
        return strlen($phone) > 7 ? substr($phone, 0, 7) . str_repeat('•', strlen($phone) - 10) . substr($phone, -3) : '•••';
    }
}
