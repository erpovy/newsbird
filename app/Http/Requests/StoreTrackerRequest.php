<?php

namespace App\Http\Requests;

use App\Enums\TrackerInterval;
use App\Models\Tracker;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTrackerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', Tracker::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'min:2', 'max:200'],
            'interval_hours' => ['required', Rule::in(self::allowedIntervalValues($this))],
            'email_notifications' => ['boolean'],
        ];
    }

    /**
     * @return list<int>
     */
    public static function allowedIntervalValues(FormRequest $request): array
    {
        return array_map(
            fn (TrackerInterval $interval): int => $interval->value,
            $request->user()->currentPlan()->allowedIntervals(),
        );
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'interval_hours.in' => 'Bu tarama sıklığı mevcut planınızda yok. Daha sık tarama için planınızı yükseltin.',
        ];
    }

    /**
     * Handle a failed authorization attempt.
     */
    protected function failedAuthorization(): never
    {
        abort(403, 'Planınızdaki görev limitine ulaştınız. Daha fazla görev için planınızı yükseltin.');
    }
}
