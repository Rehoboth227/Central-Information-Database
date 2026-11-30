<?php
declare(strict_types=1);

namespace Cis\Auth;

/** Minimal CBOR decoder (RFC 8949): enough for WebAuthn attestation objects and COSE keys. */
final class Cbor
{
    public static function decode(string $data, int &$offset = 0): mixed
    {
        $initial = self::byte($data, $offset);
        $major = $initial >> 5;
        $info = $initial & 0x1f;
        if ($major === 7) {
            return match ($info) {
                20 => false, 21 => true, 22 => null,
                default => throw new \InvalidArgumentException('Unsupported CBOR simple value or float'),
            };
        }
        $length = self::length($data, $offset, $info);
        switch ($major) {
            case 0: return $length;
            case 1: return -1 - $length;
            case 2:
            case 3:
                if ($offset + $length > strlen($data)) {
                    throw new \InvalidArgumentException('CBOR string runs past the end');
                }
                $s = substr($data, $offset, $length);
                $offset += $length;
                return $s;
            case 4:
                $list = [];
                for ($i = 0; $i < $length; $i++) {
                    $list[] = self::decode($data, $offset);
                }
                return $list;
            case 5:
                $map = [];
                for ($i = 0; $i < $length; $i++) {
                    $key = self::decode($data, $offset);
                    if (!is_int($key) && !is_string($key)) {
                        throw new \InvalidArgumentException('Unsupported CBOR map key');
                    }
                    $map[$key] = self::decode($data, $offset);
                }
                return $map;
            case 6:
                return self::decode($data, $offset); // tag: return the tagged value
        }
        throw new \InvalidArgumentException('Bad CBOR');
    }

    private static function length(string $data, int &$offset, int $info): int
    {
        if ($info < 24) {
            return $info;
        }
        $bytes = match ($info) { 24 => 1, 25 => 2, 26 => 4, 27 => 8, default => throw new \InvalidArgumentException('Indefinite CBOR lengths are not supported') };
        if ($offset + $bytes > strlen($data)) {
            throw new \InvalidArgumentException('CBOR length runs past the end');
        }
        $value = 0;
        for ($i = 0; $i < $bytes; $i++) {
            $value = ($value << 8) | ord($data[$offset++]);
        }
        if ($value < 0 || $value > 1_000_000_000) {
            throw new \InvalidArgumentException('CBOR length too large');
        }
        return $value;
    }

    private static function byte(string $data, int &$offset): int
    {
        if ($offset >= strlen($data)) {
            throw new \InvalidArgumentException('Unexpected end of CBOR');
        }
        return ord($data[$offset++]);
    }
}
