<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Http\Requests\Concerns\NormalizesScalarInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserIndexRequest extends FormRequest
{
    use NormalizesScalarInput;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => $this->trimScalarOrKeepNonScalar('q', ''),
            'role' => $this->mapScalarString('role', static fn (string $v): string => mb_strtolower($v, 'UTF-8'), ''),
            'ordenar' => $this->trimScalarOrKeepNonScalar('ordenar', 'recent'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', 'string', Rule::in(array_map(static fn (UserRole $r): string => $r->value, UserRole::cases()))],
            'ordenar' => ['nullable', 'string', Rule::in(['recent', 'name_asc', 'orders_desc'])],
        ];
    }
}
