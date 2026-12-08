<?php

namespace App\Domain\Agreements;

/** What the renter gave on the signing screen, plus where they signed from. */
final readonly class SignatureCapture
{
    /**
     * @param  array<string, string>  $initialedAt  term key => ISO time the box was initialed
     * @param  list<string>  $acknowledged  acknowledgement keys ticked
     */
    public function __construct(
        public string $signerName,
        public string $initials,
        public array $initialedAt,
        public array $acknowledged,
        public string $imageDataUrl,
        public ?string $ip = null,
        public ?string $userAgent = null,
        public ?string $deviceLabel = null,
    ) {}
}
