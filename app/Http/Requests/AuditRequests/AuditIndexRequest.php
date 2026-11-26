<?php

namespace App\Http\Requests\AuditRequests;

use App\Models\AuditEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuditIndexRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'event' => ['sometimes', 'nullable', 'string', 'max:100'],
            'actor_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'subject_type' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(AuditEvent::subjectLabels())),
            ],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],

            /*
             * The end of the range is only compared with the start when a start was
             * given: a filter that names only an end date is a legitimate query,
             * and an unconditional comparison would reject it for naming no start.
             */
            'to' => array_values(array_filter([
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
                filled($this->input('from')) ? 'after_or_equal:from' : null,
            ])),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'event.string' => 'اسم الحدث غير صحيح.',
            'event.max' => 'اسم الحدث طويل جدًا.',
            'actor_id.integer' => 'المستخدم المحدد غير صحيح.',
            'actor_id.exists' => 'المستخدم المحدد غير موجود.',
            'subject_type.in' => 'نوع السجل المحدد غير صحيح.',
            'from.date_format' => 'تاريخ بداية الفترة غير صحيح.',
            'to.date_format' => 'تاريخ نهاية الفترة غير صحيح.',
            'to.after_or_equal' => 'تاريخ نهاية الفترة يجب ألا يسبق تاريخ بدايتها.',
        ];
    }
}
