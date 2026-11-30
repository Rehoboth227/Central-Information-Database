<?php
declare(strict_types=1);

namespace Cis\Auth;

use Cis\Core\Database;
use Cis\Core\Env;

/**
 * Six-digit one-time codes sent by SMS. Codes expire after 5 minutes, allow 5 attempts,
 * and at most 3 can be requested per person in 15 minutes. Only a keyed hash is stored.
 * SMS alone is a low-assurance factor (SIM swap), so it never grants full access by itself.
 */
final class Otp
{
    public const TTL_SECONDS = 300;
    private const MAX_ATTEMPTS = 5;
    private const MAX_PER_WINDOW = 3;

    /** @return array{0:string,1:string} challenge id and the code (the code goes only to SMS) */
    public static function issue(string $personId, string $purpose): array
    {
        $db = Database::get('identity');
        $recent = $db->prepare("SELECT count(*) FROM otp_challenges WHERE person_id = ? AND created_at > now() - interval '15 minutes'");
        $recent->execute([$personId]);
        if ((int) $recent->fetchColumn() >= self::MAX_PER_WINDOW) {
            throw new \InvalidArgumentException('Too many codes requested. Wait 15 minutes and try again.');
        }
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $id = $db->query('SELECT gen_random_uuid()')->fetchColumn();
        $db->prepare("INSERT INTO otp_challenges (id, person_id, purpose, code_hash, expires_at) VALUES (?, ?, ?, ?, now() + interval '" . self::TTL_SECONDS . " seconds')")
            ->execute([$id, $personId, $purpose, self::hash($id, $code)]);
        return [$id, $code];
    }

    /** Returns the person id when the code is right, otherwise throws with a message for the user. */
    public static function verify(string $challengeId, string $code, string $purpose): string
    {
        $db = Database::get('identity');
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT *, expires_at < now() AS expired FROM otp_challenges WHERE id = ? AND purpose = ? FOR UPDATE');
            $stmt->execute([$challengeId, $purpose]);
            $c = $stmt->fetch();
            if (!$c || $c['used_at'] !== null || $c['expired'] || $c['attempts'] >= self::MAX_ATTEMPTS) {
                throw new \InvalidArgumentException('This code has expired. Request a new one.');
            }
            if (!hash_equals($c['code_hash'], self::hash($challengeId, trim($code)))) {
                $db->prepare('UPDATE otp_challenges SET attempts = attempts + 1 WHERE id = ?')->execute([$challengeId]);
                $db->commit();
                throw new \InvalidArgumentException('That code is not right. Check the SMS and try again.');
            }
            $db->prepare('UPDATE otp_challenges SET used_at = now() WHERE id = ?')->execute([$challengeId]);
            $db->commit();
            return $c['person_id'];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private static function hash(string $id, string $code): string
    {
        return hash_hmac('sha256', $id . '|' . $code, Env::require('CIS_LEDGER_PEPPER') . '|otp');
    }
}
