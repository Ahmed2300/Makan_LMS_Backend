<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Auth\Models\Teacher;
use Modules\Teachers\Http\Resources\TeacherDocumentResource;
use Modules\Teachers\Models\TeacherDocument;

class ApprovalRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $target = $this->target_type === 'teacher'
            ? Teacher::query()->find($this->target_id)
            : null;

        $documents = $target
            ? TeacherDocument::query()
                ->where('teacher_id', $target->id)
                ->orderByDesc('created_at')
                ->get()
            : collect();

        return [
            'id' => $this->id,
            'target_type' => $this->target_type,
            'target_id' => $this->target_id,
            'status' => $this->status?->value ?? $this->status,
            'reviewed_by' => $this->reviewed_by,
            'reason' => $this->reason,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'target' => $target ? [
                'id' => $target->id,
                'name' => $target->name,
                'email' => $target->email_normalized,
                'phone' => $target->phone_e164,
            ] : null,
            'documents' => TeacherDocumentResource::collection($documents)->resolve($request),
        ];
    }
}
