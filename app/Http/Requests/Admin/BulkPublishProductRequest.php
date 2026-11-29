<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

class BulkPublishProductRequest extends FormRequest
{
    public const RETURN_FILTERS = ['q', 'category_id', 'featured', 'ordenar'];

    public function authorize(): bool
    {
        return $this->user()?->can('publishCurated', Product::class) === true;
    }

    public function rules(): array
    {
        return [
            'product_ids' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'product_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'confirm_publication' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_ids.required' => 'Selecione as joias que deseja publicar.',
            'product_ids.max' => 'Selecione até 50 joias por vez.',
            'confirm_publication.accepted' => 'Confirme que revisou as joias e deseja exibi-las na loja.',
        ];
    }

    public function selectionUrl(bool $keepPage = false): string
    {
        $filters = Arr::only($this->query(), self::RETURN_FILTERS);
        $filters = array_filter($filters, is_string(...));
        if ($keepPage && filter_var($this->query('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]) !== false) {
            $filters['page'] = (int) $this->query('page');
        }

        return route('admin.products.index', ['curated' => '1', ...$filters]);
    }

    protected function getRedirectUrl(): string
    {
        return $this->selectionUrl(keepPage: true);
    }
}
