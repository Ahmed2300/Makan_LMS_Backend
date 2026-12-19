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

        $avatarUrl = $this->avatar_url ?: ($this->getFirstMediaUrl('avatar') ?: null);
        $coverUrl = $this->cover_url ?: ($this->getFirstMediaUrl('cover') ?: null);

        if (is_string($avatarUrl) && str_contains($avatarUrl, '/storage/')) {
            $path = substr($avatarUrl, strpos($avatarUrl, '/storage/'));
            $avatarUrl = $request->getSchemeAndHttpHost().$path;
        }
        if (is_string($coverUrl) && str_contains($coverUrl, '/storage/')) {
            $path = substr($coverUrl, strpos($coverUrl, '/storage/'));
            $coverUrl = $request->getSchemeAndHttpHost().$path;
        }

        $payload = [
            'id' => $this->id,
            'teacher_code' => $this->teacher_code,
            'name' => $this->name,
            'gender' => $this->account_settings['gender'] ?? 'male',
            'specialty' => $this->specialty,
            'bio' => $this->bio,
            'years_of_experience' => $this->years_of_experience,
            'stages' => $this->stages ?? [],
            'teaching_languages' => $this->teaching_languages ?? [],
            'avatar_url' => $avatarUrl,
            'cover_url' => $coverUrl,
            'curricula' => $this->whenLoaded('curricula', fn () => $this->curricula->map(fn ($c) => [
                'id' => $c->id,
                'slug' => $c->slug,
                'name_ar' => $c->name_ar,
                'name_en' => $c->name_en,
            ])),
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

        if ($isAuthenticated && $request->user()?->id === $this->id) {
            $payload['approval_status'] = $this->approval_status?->value;
            $payload['is_public_visible'] = $this->is_public_visible;
        }

        if ($request->attributes->get('exclusivity_is_scoped_viewer') === true) {
            $ownTeacherIds = $request->attributes->get('exclusivity_own_teacher_ids', []);
            $payload['is_assigned_teacher'] = is_array($ownTeacherIds) && in_array((string) $this->id, $ownTeacherIds, true);
        }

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
