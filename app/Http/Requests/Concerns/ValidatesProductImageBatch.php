<?php

namespace App\Http\Requests\Concerns;

use App\Services\Admin\ProductImageService;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

trait ValidatesProductImageBatch
{
    /** @return array<string, array<int, mixed>> */
    private function productImageRules(): array
    {
        $limits = ProductImageService::batchLimits();
        $files = $this->file('images', []);
        $files = is_array($files) ? $files : [];

        return [
            'images' => [
                'bail', 'sometimes', 'array', 'list', 'max:'.$limits['count'],
                static function (string $attribute, array $values, Closure $fail) use ($limits): void {
                    $bytes = 0;
                    foreach ($values as $file) {
                        if ($file instanceof UploadedFile && $file->isValid()) {
                            $bytes += $file->getSize();
                        }
                    }
                    if ($bytes > $limits['totalBytes']) {
                        $fail('As fotos selecionadas ultrapassam o limite total por envio.');
                    }
                },
            ],
            'images.*' => ['bail', 'required', 'file', 'max:'.intdiv($limits['fileBytes'], 1024)],
            'image_count' => ['nullable', 'integer', Rule::in([count($files)])],
            'primary_image' => ['nullable', 'integer', 'min:0', Rule::in(array_keys($files))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'images.max' => 'Selecione no máximo :max fotos por envio.',
            'images.*.max' => 'Uma das fotos ultrapassa o tamanho máximo por arquivo.',
            'image_count.in' => 'O servidor não recebeu todas as fotos selecionadas. Selecione-as novamente.',
            'primary_image.in' => 'A foto principal precisa estar entre as fotos selecionadas.',
        ];
    }
}
