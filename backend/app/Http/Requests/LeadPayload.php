<?php

namespace App\Http\Requests;

use App\Enums\LeadType;
use App\Support\Phone;
use Closure;
use Illuminate\Validation\Rule;

/** Правила проверки тела заявки с сайта. */
class LeadPayload
{
    public static function rules(): array
    {
        $utm = array_fill_keys(['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'], ['nullable', 'string', 'max:100']);

        return [
            'type' => ['required', Rule::enum(LeadType::class)],
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['bail', 'required', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (Phone::normalize($value) === null) {
                    $fail('Проверьте номер телефона');
                }
            }],
            'comment' => ['nullable', 'string', 'max:1000'],
            'unit_code' => ['nullable', 'string', 'max:10'],
            'layout' => ['nullable', 'string', 'max:20'],
            'floor' => ['nullable', 'string', 'max:3'],
            'visit_at' => ['nullable', 'required_if:type,'.LeadType::Visit->value, 'date_format:Y-m-d\TH:i', 'after_or_equal:today'],
            'page' => ['nullable', 'string', 'max:255'],
            'referrer' => ['nullable', 'string', 'max:500'],
            'ym_uid' => ['nullable', 'string', 'max:40'],
            'ga_cid' => ['nullable', 'string', 'max:60'],
            'consent' => ['accepted'],
        ] + $utm;
    }

    public static function messages(): array
    {
        return [
            'consent.accepted' => 'Нужно согласие на обработку данных',
        ];
    }
}
