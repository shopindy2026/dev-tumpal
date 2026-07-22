<?php

namespace App\Support;

final readonly class ResolvedProductImage
{
    public function __construct(
        public string $url,
        public ?string $alt_text = null,
    ) {}
}
