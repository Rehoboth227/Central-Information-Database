<?php
declare(strict_types=1);

namespace Cis\Ledger;

use Cis\Core\CanonicalJson;

/** One ledger entry. It carries hashes only, never personal data. */
final class Block
{
    public const ZERO_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public function __construct(
        public readonly int $height,
        public readonly string $prevHash,
        public readonly string $originNode,
        public readonly string $entryType,
        public readonly ?string $subjectRef,
        public readonly string $payloadHash,
        public readonly string $createdAt,
        public readonly string $blockHash = '',
        public readonly string $signature = '',
    ) {
    }

    /** The exact fields that are hashed. Changing any of them changes the block hash. */
    public function header(): array
    {
        return [
            'height' => $this->height,
            'prev_hash' => $this->prevHash,
            'origin_node' => $this->originNode,
            'entry_type' => $this->entryType,
            'subject_ref' => $this->subjectRef,
            'payload_hash' => $this->payloadHash,
            'created_at' => $this->createdAt,
        ];
    }

    public function computeHash(): string
    {
        return CanonicalJson::hash($this->header());
    }

    public function sealed(): self
    {
        $hash = $this->computeHash();
        return new self(
            $this->height, $this->prevHash, $this->originNode, $this->entryType, $this->subjectRef,
            $this->payloadHash, $this->createdAt, $hash, NodeKeys::sign($this->originNode, $hash)
        );
    }

    /** Returns null if the block is internally valid, otherwise the reason it is not. */
    public function problem(): ?string
    {
        if ($this->computeHash() !== $this->blockHash) {
            return "block {$this->height}: contents do not match its hash (altered)";
        }
        if (!NodeKeys::verify($this->originNode, $this->blockHash, $this->signature)) {
            return "block {$this->height}: signature by node {$this->originNode} is invalid";
        }
        return null;
    }

    public static function fromRow(array $r): self
    {
        return new self(
            (int) $r['height'], $r['prev_hash'], $r['origin_node'], $r['entry_type'], $r['subject_ref'],
            $r['payload_hash'], $r['created_at'], $r['block_hash'], $r['signature']
        );
    }

    public function toRow(): array
    {
        return $this->header() + ['block_hash' => $this->blockHash, 'signature' => $this->signature];
    }
}
