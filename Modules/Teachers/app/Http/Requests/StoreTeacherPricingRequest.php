<?php

declare(strict_types=1);

namespace Modules\Teachers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeacherPricingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'currency' => ['required', 'string', Rule::in(['EGP', 'SAR', 'AED', 'USD', 'EUR'])],
            'price_per_session' => ['required', 'numeric', 'min:1', 'max:100000'],
        ];
    }
}
