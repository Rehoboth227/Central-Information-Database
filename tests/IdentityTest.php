<?php
declare(strict_types=1);

use Cis\Enrolment\PacketCrypto;
use Cis\Identity\DuplicateDetector;
use Cis\Identity\Importer;
use Cis\Identity\RecordHash;
use Cis\Identity\Validate;
use Cis\Ledger\Merkle;
use Cis\Ledger\NodeKeys;

NodeKeys::init();
$person = fn (array $o = []) => $o + [
    'nin' => '12345678901', 'first_name' => 'Adaeze', 'middle_name' => 'Chioma', 'last_name' => 'Okoro', 'date_of_birth' => '1994-03-12',
    'sex' => 'F', 'birth_state' => 'Imo', 'phone' => '+2348031234567', 'biometric_ref' => null, 'father_nin' => null, 'mother_nin' => null,
];

return [
    'Merkle proofs verify for every leaf, odd counts included' => function () {
        foreach ([1, 2, 5, 8, 13] as $n) {
            $leaves = array_map(fn ($i) => hash('sha256', "r{$i}"), range(1, $n));
            $root = Merkle::root($leaves);
            foreach ($leaves as $i => $leaf) {
                check(Merkle::verify($leaf, Merkle::proof($leaves, $i), $root), "proof failed for leaf {$i} of {$n}");
            }
        }
    },
    'a changed record does not verify against the anchored Merkle root' => function () {
        $leaves = array_map(fn ($i) => hash('sha256', "r{$i}"), range(1, 9));
        $root = Merkle::root($leaves);
        check(!Merkle::verify(hash('sha256', 'altered'), Merkle::proof($leaves, 4), $root), 'altered leaf verified');
    },
    'record hash changes when any identity field changes' => function () use ($person) {
        $base = RecordHash::person($person());
        foreach (['first_name' => 'Ada', 'date_of_birth' => '1994-03-13', 'phone' => '+2348030000000', 'status' => 'merged'] as $f => $v) {
            check(RecordHash::person($person([$f => $v])) !== $base, "{$f} change not detected");
        }
    },
    'BVN comparison classifies each kind of difference' => function () use ($person) {
        $nimc = $person();
        $kinds = fn (array $bvn) => array_column(Importer::compare($nimc, $bvn + $nimc), 1);
        check($kinds([]) === [], 'identical records flagged');
        check($kinds(['last_name' => 'Okroo']) === ['NAME_SPELLING'], 'misspelling');
        check($kinds(['first_name' => 'Okoro', 'last_name' => 'Adaeze']) === ['NAME_ORDER'], 'name order');
        check($kinds(['date_of_birth' => '1994-12-03']) === ['DOB'], 'date of birth');
        check($kinds(['phone' => '+2348099999999']) === ['PHONE'], 'phone');
        check($kinds(['first_name' => 'ADAEZE ']) === [], 'case and spaces should not count');
    },
    'duplicate scoring: look-alikes flagged, family and different prints excluded' => function () use ($person) {
        $a = $person();
        check(DuplicateDetector::score($a, $person(['nin' => '22222222222', 'middle_name' => null]))[0] >= DuplicateDetector::DEMOGRAPHIC_THRESHOLD, 'look-alike missed');
        check(DuplicateDetector::score($a, $person(['nin' => '22222222222', 'first_name' => 'Ngozi']))[0] === 0, 'different first name flagged');
        check(DuplicateDetector::score($a, $person(['nin' => '22222222222', 'sex' => 'M']))[0] === 0, 'different sex flagged');
        check(DuplicateDetector::score($person(['biometric_ref' => 'BIO-1']), $person(['nin' => '22222222222', 'biometric_ref' => 'BIO-2']))[0] === 0, 'different prints flagged');
        check(DuplicateDetector::score($a, $person(['nin' => '22222222222', 'mother_nin' => '12345678901']))[0] === 0, 'mother and child flagged');
    },
    'validation rejects bad input' => function () {
        check(Validate::nin('01234567890') !== null && Validate::nin('1234567890') !== null && Validate::nin('12345678901') === null, 'NIN');
        check(Validate::date('2026-02-30') !== null && Validate::date('2999-01-01') !== null && Validate::date('1990-05-01') === null, 'date');
        check(Validate::name('<script>') !== null && Validate::name("O'Neil-Ade") === null, 'name');
        check(Validate::phone('08031234567') !== null && Validate::phone('+2348031234567') === null, 'phone');
    },
    'sealed packets open only at their own node' => function () {
        $env = PacketCrypto::seal('osun', 'KIT-TEST01', ['first_name' => 'Ade']);
        check(PacketCrypto::open($env) === ['first_name' => 'Ade'], 'round trip');
        expectFailure(fn () => PacketCrypto::open(['node' => 'fct'] + $env), 'opened at the wrong node');
    },
    'altered packets are refused' => function () {
        $env = PacketCrypto::seal('lagos', 'KIT-TEST01', ['first_name' => 'Ade']);
        $ct = NodeKeys::b64urlDecode($env['ct']);
        $ct[3] = chr(ord($ct[3]) ^ 1);
        expectFailure(fn () => PacketCrypto::open(['ct' => NodeKeys::b64url($ct)] + $env), 'altered ciphertext opened');
        expectFailure(fn () => PacketCrypto::open(['captured_at' => '2020-01-01T00:00:00Z'] + $env), 'altered capture time accepted');
        expectFailure(fn () => PacketCrypto::open(['kit_id' => 'KIT-OTHER1'] + $env), 'altered kit id accepted');
    },
];
