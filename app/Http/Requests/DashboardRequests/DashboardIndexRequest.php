<?php

namespace App\Http\Requests\DashboardRequests;

use App\Metrics\Period;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardIndexRequest extends FormRequest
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
        /*
         * The two dates are only meaningful for a custom range. They are required
         * there and optional everywhere else, which is spelled out per rule rather
         * than with `required_if`: a `sometimes` field skips every rule when it is
         * absent, including the implicit ones, so a custom preset with no dates
         * would otherwise sail through validation and quietly show all time.
         */
        $isCustom = $this->input('preset') === Period::CUSTOM;

        return [
            'preset' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(Period::presets())),
            ],

            'from' => array_values(array_filter([
                'nullable',
                'date_format:Y-m-d',
                $isCustom ? 'required' : null,
            ])),

            'to' => array_values(array_filter([
                'nullable',
                'date_format:Y-m-d',
                $isCustom ? 'required' : null,
                $isCustom ? 'after_or_equal:from' : null,
            ])),
        ];
    }

    /**
     * The window the dashboard was asked for, or null for all time.
     *
     * The from/to pair is only read for the custom preset. Every other preset
     * decides its own bounds, so a hand-edited query string cannot stretch "this
     * month" into a range of its own making.
     */
    public function period(): ?Period
    {
        $preset = $this->validated('preset') ?? Period::ALL;

        if ($preset !== Period::CUSTOM) {
            return Period::forPreset($preset);
        }

        $from = $this->validated('from');
        $to = $this->validated('to');

        if ($from === null || $to === null) {
            return null;
        }

        return Period::forPreset(
            Period::CUSTOM,
            CarbonImmutable::parse($from),
            CarbonImmutable::parse($to),
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'preset.in' => 'الفترة المحددة غير صحيحة.',
            'preset.string' => 'الفترة المحددة غير صحيحة.',

            'from.required' => 'يرجى تحديد تاريخ بداية الفترة المخصصة.',
            'from.date_format' => 'تاريخ بداية الفترة غير صحيح.',

            'to.required' => 'يرجى تحديد تاريخ نهاية الفترة المخصصة.',
            'to.date_format' => 'تاريخ نهاية الفترة غير صحيح.',
            'to.after_or_equal' => 'تاريخ نهاية الفترة يجب ألا يسبق تاريخ بدايتها.',
        ];
    }
}
