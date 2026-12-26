<?php

namespace App\Http\Requests;

use App\Enums\RefundStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RefundResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $validationRules = [
            'order_id' => ['required', 'uuid'],
            'refund_ref' => ['required', 'uuid'],
            'status' => ['required', Rule::enum(RefundStatus::class)],
        ];

        return $validationRules;
    }
}
