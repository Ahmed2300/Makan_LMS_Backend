<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Auth\Models\Admin;

/**
 * @mixin Admin
 */
class AdminResource extends JsonResource
{
    public function __construct(
        mixed $resource,
        private readonly ?bool $isSelf = null,
        private readonly ?bool $canManage = null,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $roleName = $this->roles->isNotEmpty()
            ? (string) $this->roles->first()->name
            : (string) ($this->rbac_role ?? 'support_agent');

        $payload = [
            'id' => $this->id,
            'guard' => 'admin',
            'name' => $this->name,
            'email_normalized' => $this->email_normalized,
            'phone_e164' => $this->phone_e164,
            'rbac_role' => $roleName,
            'is_active' => $this->is_active,
            'approval_status' => $this->is_active ? 'ACTIVE' : 'SUSPENDED',
            'created_at' => $this->created_at?->toIso8601String(),
        ];

        if ($this->isSelf !== null && $this->canManage !== null) {
            $payload['is_self'] = $this->isSelf;
            $payload['can_manage'] = $this->canManage;
            $payload['can_reset_password'] = $this->canManage;
        }

        return $payload;
    }
}
