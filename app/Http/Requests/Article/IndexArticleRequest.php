<?php

declare(strict_types=1);

namespace App\Http\Requests\Article;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexArticleRequest extends FormRequest
{
    public const CATEGORIES = [
        'Bisnis',
        'Edukasi',
        'Informasi',
        'Keuangan',
        'Komunitas',
        'Regulasi & Kebijakan',
        'Simpan Pinjam',
        'Teknologi',
        'Tips Koperasi',
        'Lainnya',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'category' => ['sometimes', 'nullable', 'string', Rule::in(self::CATEGORIES)],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'featured' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{
     *     category: string|null,
     *     search: string|null,
     *     featured: bool,
     *     per_page: int
     * }
     */
    public function filters(): array
    {
        return [
            'category' => $this->validated('category'),
            'search' => $this->validated('search'),
            'featured' => $this->boolean('featured'),
            'per_page' => (int) ($this->validated('per_page') ?? 10),
        ];
    }
}
