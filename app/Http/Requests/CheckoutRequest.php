<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('cart'))) {
            $this->merge(['cart' => json_decode($this->input('cart'), true, 8)]);
        }
    }

    public function rules(): array
    {
        return [
            'checkout_key' => 'required|uuid',
            'payment_method' => 'required|in:cash,card,gcash,maya,pricelocq',
            'amount_tendered' => 'required_if:payment_method,cash|nullable|numeric|decimal:0,2|min:0|max:9999999999.99',
            'reference_no' => 'nullable|string|max:80',
            'promotion' => 'nullable|boolean',
            'cart' => 'sometimes|required|array|list',
            'cart.*' => 'required|array:type,item_id,basis,amount,unit_price,pack_size',
            'cart.*.type' => 'required|in:fuel,lubricant',
            'cart.*.item_id' => 'required|integer|min:1',
            'cart.*.basis' => 'required|in:liters,pesos,packages',
            'cart.*.amount' => 'required|numeric|decimal:0,2|gt:0|max:9999999',
            'cart.*.unit_price' => 'required|numeric|decimal:0,4|gt:0|max:999999.9999',
            'cart.*.pack_size' => 'nullable|in:1L,4L',
            'quoted_total' => 'required_with:cart|numeric|decimal:0,2|min:0|max:9999999999.99',
            'cart_session_key' => 'nullable|uuid',
        ];
    }
}
