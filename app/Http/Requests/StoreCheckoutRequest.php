<?php

namespace App\Http\Requests;

use App\Models\Delivery;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCheckoutRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === User::ROLE_BUYER;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000'],
            'fulfillment' => ['required', 'array', 'min:1', 'max:50'],
            'fulfillment.*' => ['required', Rule::in([
                Delivery::METHOD_PICKUP,
                Delivery::METHOD_SELLER_DELIVERY,
            ])],
            'recipient_name' => ['required', 'string', 'max:150'],
            'recipient_phone' => ['required', 'string', 'max:20'],
            'delivery_address' => ['nullable', 'string', 'max:1000'],
            'buyer_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Keranjang belanja masih kosong.',
            'items.min' => 'Tambahkan minimal satu produk ke keranjang.',
            'fulfillment.required' => 'Pilih cara pemenuhan untuk setiap produk.',
            'fulfillment.min' => 'Pilih cara pemenuhan untuk setiap produk.',
            'recipient_name.required' => 'Nama penerima wajib diisi.',
            'recipient_phone.required' => 'Nomor telepon penerima wajib diisi.',
        ];
    }
}
