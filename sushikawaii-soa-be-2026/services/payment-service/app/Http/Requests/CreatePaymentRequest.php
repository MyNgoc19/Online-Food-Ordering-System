<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreatePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'idempotency_key' => $this->header('Idempotency-Key'),
        ]);
    }

    public function rules(): array
    {
        return [
            'order_id' => [
                'required',
                'uuid',
            ],

            'order_code' => [
                'required',
                'string',
                'max:100',
            ],

            'customer_id' => [
                'required',
                'uuid',
            ],

            'amount' => [
                'required',
                'numeric',
                'regex:/^\d+(?:\.00)?$/',
                'min:1000',
                'max:1000000000',
            ],

            'idempotency_key' => [
                'required',
                'string',
                'max:100',
            ],

            'metadata' => [
                'nullable',
                'array',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'order_id.required' => 'Order ID is required.',
            'order_id.uuid' => 'Order ID must be a valid UUID.',

            'order_code.required' => 'Order code is required.',

            'amount.required' => 'Payment amount is required.',
            'amount.regex' => 'Payment amount must be a whole VND amount.',
            'amount.min' => 'Payment amount must be at least 1000 VND.',

            'idempotency_key.required' => 'Idempotency-Key header is required.',
        ];
    }
}
