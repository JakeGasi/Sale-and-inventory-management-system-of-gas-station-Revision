<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TankChartRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reference' => 'required|string|max:150',
            'method' => 'required|in:median,mean',
            'interpolate' => 'required|boolean',
            'confirmed' => 'accepted',
            'points' => 'required|string|max:50000',
        ];
    }
}
