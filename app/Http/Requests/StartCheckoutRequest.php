<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StartCheckoutRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalise the phone number to iyzico's +90XXXXXXXXXX format before validating.
     */
    protected function prepareForValidation(): void
    {
        $digits = preg_replace('/\D+/', '', (string) $this->input('gsm_number'));
        $digits = preg_replace('/^(90|0)/', '', (string) $digits);

        $this->merge(['gsm_number' => $digits === '' ? '' : '+90'.$digits]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'surname' => ['required', 'string', 'max:60'],
            'identity_number' => ['required', 'digits:11'],
            'gsm_number' => ['required', 'regex:/^\+905\d{9}$/'],
            'city' => ['required', 'string', 'max:60'],
            'address' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'gsm_number.regex' => 'Geçerli bir cep telefonu numarası girin (5XX XXX XX XX).',
            'identity_number.digits' => 'T.C. kimlik numarası 11 haneli olmalıdır.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'surname' => 'soyad',
            'identity_number' => 'T.C. kimlik numarası',
            'gsm_number' => 'cep telefonu',
            'city' => 'şehir',
            'address' => 'adres',
        ];
    }
}
