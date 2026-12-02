<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\Brand;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\AccountProductDiscount>
 */
class AccountProductDiscountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'account_id' => Account::factory(),
            'product_id' => fn () => Product::factory()->create(['brand_id' => Brand::factory()->create()->id])->id,
            'discount_1' => $this->faker->randomElement([5, 10, 12.5]),
            'discount_2' => null,
            'discount_3' => null,
        ];
    }

    /**
     * A row kept with no percentage: no discount for that product, even when the account has one.
     */
    public function withoutDiscount(): static
    {
        return $this->state(fn () => [
            'discount_1' => null,
            'discount_2' => null,
            'discount_3' => null,
        ]);
    }
}
