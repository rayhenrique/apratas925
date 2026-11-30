<?php

namespace App\Http\Requests\Admin;

use App\Services\StorefrontAudience;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        return ['periodo' => ['sometimes', 'required', 'integer', Rule::in(StorefrontAudience::PERIODS)]];
    }
}
