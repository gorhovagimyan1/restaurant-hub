<?php

namespace App\Http\Requests\Dashboard;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStockRequest extends FormRequest
{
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
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            // The new count; null = stop tracking this product.
            'items.*.stock_quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            // A delivery, added to whatever is left by now.
            'items.*.add' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
