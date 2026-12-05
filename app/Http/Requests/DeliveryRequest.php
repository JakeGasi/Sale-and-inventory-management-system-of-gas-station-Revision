<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DeliveryRequest extends FormRequest
{
    public const LITERS = 'numeric|decimal:0,2|gt:0|max:9999999999.99';

    public function rules(): array
    {
        return [
            'delivery_no' => 'required|string|max:30|unique:deliveries',
            'fuel_tank_id' => 'required|exists:fuel_tanks,id,is_active,1',
            'supplier' => 'required|string|max:255',
            'invoice_liters' => 'required|'.self::LITERS,
            'received_liters' => 'required|'.self::LITERS,
            'delivered_at' => 'required|date_format:Y-m-d\TH:i',
            'pre' => 'nullable|array|list|max:3',
            'pre.*' => 'nullable|integer|min:0|max:100000',
            'post' => 'nullable|array|list|max:3',
            'post.*' => 'nullable|integer|min:0|max:100000',
        ];
    }
}
