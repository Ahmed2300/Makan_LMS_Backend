<?php

declare(strict_types=1);

namespace Modules\Admin\DTOs;

final readonly class UpsertLookupDto
{
    public function __construct(
        public string $slug,
        public string $nameAr,
        public string $nameEn,
        public bool $isActive,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            slug: strtolower(trim($data['slug'])),
            nameAr: trim($data['name_ar']),
            nameEn: trim($data['name_en']),
            isActive: (bool) ($data['is_active'] ?? true),
        );
    }
}
