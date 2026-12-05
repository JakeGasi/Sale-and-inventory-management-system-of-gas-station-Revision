<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TankReadingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'fuel_tank_id' => 'required|integer|exists:fuel_tanks,id,is_active,1',
            'reading_type' => 'required|in:opening,closing',
            'readings' => 'required|array|list|size:3',
            'readings.*' => 'required|integer|min:0|max:100000',
            'notes' => 'nullable|string|max:500',
        ];
    }
}
