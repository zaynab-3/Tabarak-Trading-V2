<?php

namespace App\Http\Requests\Products;

use Illuminate\Validation\Rule;

class BulkProductIndexRequest extends ProductIndexRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'missing' => ['nullable', Rule::in(['any', 'weight', 'case', 'price'])],
        ];
    }
}
