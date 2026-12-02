<?php

namespace App\Http\Requests;

use App\Models\AccountProductDiscount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountProductDiscountRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->user()->can('account product discount create');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return self::discountRules($this->input('account_id'));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::discountMessages();
    }

    /**
     * The rules shared by adding and editing: one row per product of an account, and each
     * percentage from 0 to 100 or left blank.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function discountRules(mixed $accountId, ?int $ignoreId = null): array
    {
        return [
            'account_id' => [
                'required',
                Rule::exists(\App\Models\Account::class, 'id')->whereNull('deleted_at'),
            ],
            'product_id' => [
                'required',
                Rule::exists(\App\Models\Product::class, 'id')->whereNull('deleted_at'),
                Rule::unique(AccountProductDiscount::class, 'product_id')
                    ->where('account_id', (int) $accountId)
                    ->whereNull('deleted_at')
                    ->ignore($ignoreId),
            ],
            'discount_1' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_2' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_3' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function discountMessages(): array
    {
        return [
            'account_id.required' => 'Choose the account.',
            'account_id.exists'   => 'The account was not found.',
            'product_id.required' => 'Choose the product.',
            'product_id.exists'   => 'The product was not found.',
            'product_id.unique'   => 'This product already has a discount for this account. Edit that one instead.',
            'discount_*.numeric'  => 'Enter the discount as a number, for example 10 for 10%.',
            'discount_*.min'      => 'A discount cannot be below 0%.',
            'discount_*.max'      => 'A discount cannot be above 100%.',
        ];
    }
}
