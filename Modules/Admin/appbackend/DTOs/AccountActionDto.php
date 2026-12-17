<?php

declare(strict_types=1);

namespace Modules\Admin\DTOs;

final readonly class AccountActionDto
{
    public function __construct(
        public string $reason,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(reason: trim($data['reason']));
    }
}
