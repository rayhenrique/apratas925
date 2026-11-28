<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

class ProductCatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => $this->filled('q') ? trim((string) $this->input('q')) : null,
            'categoria' => $this->filled('categoria') ? trim((string) $this->input('categoria')) : null,
            'ordenar' => $this->filled('ordenar') ? trim((string) $this->input('ordenar')) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'string', 'max:120'],
            'ordenar' => ['nullable', 'string', 'in:destaque,recentes,menor_preco,maior_preco,nome'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function escapedSearchTerm(): ?string
    {
        $term = $this->validated('q');

        if (! is_string($term) || $term === '') {
            return null;
        }

        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }

    public function categorySlug(): ?string
    {
        $slug = $this->validated('categoria');

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    public function sortOption(): string
    {
        return (string) ($this->validated('ordenar') ?? 'destaque');
    }
}
