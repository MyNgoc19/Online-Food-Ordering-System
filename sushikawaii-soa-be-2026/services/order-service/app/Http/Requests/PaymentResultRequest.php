<?php

namespace App\Http\Requests;

use App\Enums\PaymentResultStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PaymentResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $validationRules = [
            'order_id' => ['required', 'uuid'],
            'payment_status' => [
                'required',
                Rule::enum(PaymentResultStatus::class),
            ],
            'amount' => ['required', 'numeric', 'min:0'],
        ];

        return $validationRules;
    }
}
