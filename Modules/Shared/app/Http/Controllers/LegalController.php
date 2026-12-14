<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Controllers;

use Illuminate\Http\JsonResponse;

class LegalController extends BaseApiController
{
    public function show(string $page): JsonResponse
    {
        return match ($page) {
            'terms' => $this->ok([
                'slug' => 'terms',
                'title_ar' => 'الشروط والأحكام',
                'law_reference' => 'Egyptian Data Protection Law 151/2020',
                'version' => '1.0',
                'content_ar' => 'باستخدامك منصة مكان التعليمية فإنك توافق على شروط الاستخدام وسياسة التسجيل والعمولات المعتمدة.',
            ]),
            'privacy' => $this->ok([
                'slug' => 'privacy',
                'title_ar' => 'سياسة الخصوصية وحماية البيانات',
                'law_reference' => 'Egyptian Data Protection Law 151/2020',
                'version' => '1.0',
                'cookies_consent_required' => true,
                'content_ar' => 'تلتزم منصة مكان بحماية بيانات الطلاب وأولياء الأمور والمدرسين والوكلاء وفق قانون حماية البيانات المصري رقم 151 لسنة 2020.',
            ]),
            default => $this->error('Legal document not found.', 404),
        };
    }
}
