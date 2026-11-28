<?php

namespace App\Http\Requests\Admin;

use App\Enums\CheckoutChannel;
use App\Enums\OrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => is_scalar($this->input('q')) ? trim((string) $this->input('q')) : null,
            'status' => is_scalar($this->input('status')) ? trim((string) $this->input('status')) : null,
            'channel' => is_scalar($this->input('channel')) ? trim((string) $this->input('channel')) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases()))],
            'channel' => ['nullable', 'string', Rule::in(array_map(static fn (CheckoutChannel $c): string => $c->value, CheckoutChannel::cases()))],
        ];
    }
}
