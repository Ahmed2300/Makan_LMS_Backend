<?php

declare(strict_types=1);

namespace Modules\Teachers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherDirectoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isAuthenticated = $request->user() !== null;

        $payload = [
            'id' => $this->id,
            'teacher_code' => $this->teacher_code,
            'name' => $this->name,
            'specialty' => $this->specialty,
            'bio' => $this->bio,
            'subjects' => $this->whenLoaded('subjects', fn () => $this->subjects->map(fn ($s) => [
                'id' => $s->id,
                'slug' => $s->slug,
                'name_ar' => $s->name_ar,
                'name_en' => $s->name_en,
            ])),
            'intro_video' => $this->whenLoaded('introVideo', fn () => $this->introVideo ? [
                'provider' => $this->introVideo->provider->value,
                'url' => $this->introVideo->url_or_key,
            ] : null),
            'price_hidden_for_visitor' => ! $isAuthenticated,
        ];

        // FR-DIR-001: Strip pricing completely from JSON for unauthenticated visitors
        if ($isAuthenticated) {
            $payload['price_per_session'] = $this->price_per_session;
            $payload['pricing'] = $this->whenLoaded('pricing', fn () => $this->pricing->map(fn ($p) => [
                'id' => $p->id,
                'currency' => $p->currency,
                'price_per_session' => $p->price_per_session,
            ]));
        }

        return $payload;
    }
}
