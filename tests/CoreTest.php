<?php
declare(strict_types=1);

use Cis\Core\CanonicalJson;
use Cis\Core\Crypto;
use Cis\Core\Lang;
use Cis\Ledger\Block;
use Cis\Ledger\NodeKeys;

NodeKeys::init();

return [
    'canonical JSON ignores key order' => function () {
        check(CanonicalJson::encode(['b' => 1, 'a' => ['y' => 2, 'x' => 3]]) === CanonicalJson::encode(['a' => ['x' => 3, 'y' => 2], 'b' => 1]), 'key order changed the output');
    },
    'canonical JSON rejects floats' => function () {
        expectFailure(fn () => CanonicalJson::encode(['amount' => 1.5]), 'float was accepted');
    },
    'a signed block verifies' => function () {
        $block = (new Block(0, Block::ZERO_HASH, 'lagos', 'TEST', null, str_repeat('a', 64), '2026-11-30T00:00:00.000000Z'))->sealed();
        check($block->problem() === null, 'fresh block failed verification');
    },
    'an altered block is detected' => function () {
        $b = (new Block(0, Block::ZERO_HASH, 'lagos', 'TEST', null, str_repeat('a', 64), '2026-11-30T00:00:00.000000Z'))->sealed();
        $altered = new Block(0, Block::ZERO_HASH, 'lagos', 'TEST', null, str_repeat('b', 64), $b->createdAt, $b->blockHash, $b->signature);
        check(str_contains((string) $altered->problem(), 'altered'), 'altered payload hash was not detected');
    },
    'a block re-hashed by an attacker fails the signature check' => function () {
        $b = (new Block(0, Block::ZERO_HASH, 'lagos', 'TEST', null, str_repeat('a', 64), '2026-11-30T00:00:00.000000Z'))->sealed();
        $forged = new Block(0, Block::ZERO_HASH, 'lagos', 'TEST', null, str_repeat('b', 64), $b->createdAt);
        $forged = new Block(0, Block::ZERO_HASH, 'lagos', 'TEST', null, str_repeat('b', 64), $b->createdAt, $forged->computeHash(), $b->signature);
        check(str_contains((string) $forged->problem(), 'signature'), 'forged block passed');
    },
    'a block signed by one node cannot claim to come from another' => function () {
        $b = (new Block(0, Block::ZERO_HASH, 'osun', 'TEST', null, str_repeat('a', 64), '2026-11-30T00:00:00.000000Z'))->sealed();
        $claim = new Block(0, Block::ZERO_HASH, 'fct', 'TEST', null, str_repeat('a', 64), $b->createdAt);
        $claim = new Block(0, Block::ZERO_HASH, 'fct', 'TEST', null, str_repeat('a', 64), $b->createdAt, $claim->computeHash(), $b->signature);
        check($claim->problem() !== null, 'signature from osun accepted as fct');
    },
    'sensitive data encrypts and decrypts, and context is bound' => function () {
        if (!Cis\Core\Env::get('CIS_DATA_KEY')) {
            return 'skip: CIS_DATA_KEY not set';
        }
        $blob = Crypto::encrypt('ISLAM', 'religion:12345678901');
        check(Crypto::decrypt($blob, 'religion:12345678901') === 'ISLAM', 'round trip failed');
        expectFailure(fn () => Crypto::decrypt($blob, 'religion:99999999999'), 'ciphertext moved to another person decrypted');
    },
    'translations fall back to English' => function () {
        check(Lang::t('status.title', [], 'yo') === Lang::t('status.title'), 'no fallback');
        check(Lang::t('status.title', [], 'xx') === 'System status', 'unknown language not handled');
    },
];
