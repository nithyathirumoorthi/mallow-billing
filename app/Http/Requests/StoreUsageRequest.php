<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreUsageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('idempotency_key') && $this->headers->has('Idempotency-Key')) {
            $this->merge([
                'idempotency_key' => $this->headers->get('Idempotency-Key'),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'occurred_at' => ['sometimes', 'date'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ];
    }
}
