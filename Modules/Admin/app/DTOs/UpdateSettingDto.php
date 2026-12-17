<?php

declare(strict_types=1);

namespace Modules\Admin\DTOs;

final readonly class UpdateSettingDto
{
    public function __construct(
        public string $key,
        public string $category,
        public array $valueJson,
        public ?string $description,
        public bool $isPublic,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            key: $data['key'],
            category: $data['category'],
            valueJson: $data['value_json'],
            description: $data['description'] ?? null,
            isPublic: (bool) ($data['is_public'] ?? false),
        );
    }
}
