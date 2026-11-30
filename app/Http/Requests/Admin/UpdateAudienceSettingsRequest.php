<?php

namespace App\Http\Requests\Admin;

use App\Models\StoreSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAudienceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', 'string', Rule::in(StoreSetting::AUDIENCE_MODES)],
            'approval' => $this->input('mode') === 'off' ? ['exclude'] : ['required', 'accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'approval.required' => 'Confirme a homologação da avaliação de legítimo interesse para ativar a medição.',
            'approval.accepted' => 'Confirme a homologação da avaliação de legítimo interesse para ativar a medição.',
        ];
    }
}
