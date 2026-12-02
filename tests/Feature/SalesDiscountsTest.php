<?php

namespace Tests\Feature;

use App\Http\Livewire\SalesOrder\SalesOrderTotal;
use App\Models\Account;
use App\Models\AccountLogin;
use App\Models\AccountProductDiscount;
use App\Models\Brand;
use App\Models\Company;
use App\Models\Discount;
use App\Models\PriceCode;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderProduct;
use App\Models\SalesOrderProductUom;
use App\Models\User;
use App\Services\LineDiscounts;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Sales order discounts are taken per line: the product's own discount for the account, else the
 * account's discount, else none. Nothing is taken off the order total afterwards.
 */
class SalesDiscountsTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;
    private SalesOrderService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('activitylog.enabled', false);

        $this->company = Company::factory()->create();
        $this->service = app(SalesOrderService::class);
    }

    private function makeAccount(?Discount $discount = null): Account
    {
        return Account::factory()->create([
            'company_id'         => $this->company->id,
            'price_code'         => 'A',
            'line_discount_code' => null,
            'sales_order_uom'    => null,
            'discount_id'        => $discount?->id,
        ]);
    }

    private function makeDiscount(float $first, ?float $second = null, ?float $third = null): Discount
    {
        return Discount::create([
            'company_id'    => $this->company->id,
            'discount_code' => 'T'.random_int(1000, 9999),
            'description'   => 'Test discount',
            'discount_1'    => $first,
            'discount_2'    => $second,
            'discount_3'    => $third,
        ]);
    }

    private function makeProduct(float $price = 100): Product
    {
        $product = Product::factory()->create([
            'brand_id'             => Brand::factory()->create(['brand' => 'TEST BRAND'])->id,
            'stock_uom'            => 'EA',
            'order_uom'            => 'CS',
            'order_uom_conversion' => 12,
            'order_uom_operator'   => 'M',
            'other_uom'            => 'BOX',
        ]);

        PriceCode::factory()->create([
            'company_id'    => $this->company->id,
            'product_id'    => $product->id,
            'code'          => 'A',
            'selling_price' => $price,
            'price_basis'   => 'S',
        ]);

        return $product;
    }

    /**
     * @param  array<int, array{0: Product, 1: array<string, float|int>}>  $lines product and its quantity per UOM
     * @return array<string, mixed>
     */
    private function totals(Account $account, array $lines): array
    {
        $data = [];
        foreach ($lines as [$product, $uoms]) {
            $data[$product->id] = [
                'product' => $product,
                'data'    => collect($uoms)->map(fn ($quantity) => ['quantity' => $quantity])->all(),
            ];
        }

        return $this->service->calculateOrderTotals($data, $account);
    }

    public function test_a_product_without_its_own_discount_gets_the_account_discount_on_each_line(): void
    {
        $account = $this->makeAccount($this->makeDiscount(10));
        $product = $this->makeProduct();

        $result = $this->totals($account, [[$product, ['EA' => 3, 'CS' => 1]]]);

        $ea = $result['items'][$product->id]['data']['EA'];
        $cs = $result['items'][$product->id]['data']['CS'];

        $this->assertEquals(300, $ea['total']);
        $this->assertEquals(270, $ea['discounted']);
        $this->assertEquals(1200, $cs['total']);
        $this->assertEquals(1080, $cs['discounted']);
        $this->assertSame('10%', $ea['discount']);
        $this->assertSame(LineDiscounts::ACCOUNT, $ea['discount_source']);
        $this->assertEquals(1500, $result['total']);
        $this->assertEquals(1350, $result['grand_total']);
    }

    public function test_a_product_discount_replaces_the_account_discount_and_compounds(): void
    {
        $account = $this->makeAccount($this->makeDiscount(20));
        $product = $this->makeProduct();
        AccountProductDiscount::factory()->create([
            'account_id' => $account->id,
            'product_id' => $product->id,
            'discount_1' => 10,
            'discount_2' => 5,
        ]);

        $result = $this->totals($account, [[$product, ['EA' => 3]]]);
        $line = $result['items'][$product->id]['data']['EA'];

        $this->assertEquals(256.5, $line['discounted']);
        $this->assertSame('10% + 5%', $line['discount']);
        $this->assertSame(LineDiscounts::PRODUCT, $line['discount_source']);
        $this->assertSame([10.0, 5.0, 0.0], $line['discount_steps']);
        $this->assertEquals(256.5, $result['grand_total']);
    }

    /**
     * Each product is discounted on its own line, so the order total is not the account discount
     * taken off the whole order: 285 + 180, where the old way gave 500 less 10% = 450.
     */
    public function test_products_with_and_without_their_own_discount_are_discounted_line_by_line(): void
    {
        $account = $this->makeAccount($this->makeDiscount(10));
        $own = $this->makeProduct();
        $fallback = $this->makeProduct();
        AccountProductDiscount::factory()->create(['account_id' => $account->id, 'product_id' => $own->id, 'discount_1' => 5]);

        $result = $this->totals($account, [[$own, ['EA' => 3]], [$fallback, ['EA' => 2]]]);

        $this->assertEquals(285, $result['items'][$own->id]['data']['EA']['discounted']);
        $this->assertEquals(180, $result['items'][$fallback->id]['data']['EA']['discounted']);
        $this->assertEquals(500, $result['total']);
        $this->assertEquals(465, $result['grand_total']);
    }

    public function test_product_totals_stay_gross_and_the_net_is_kept_beside_them(): void
    {
        $account = $this->makeAccount($this->makeDiscount(10));
        $product = $this->makeProduct();

        $result = $this->totals($account, [[$product, ['EA' => 3]]]);

        $this->assertEquals(300, $result['items'][$product->id]['product_total']);
        $this->assertEquals(270, $result['items'][$product->id]['product_net']);
    }

    public function test_a_product_discount_with_no_percentage_means_no_discount_even_when_the_account_has_one(): void
    {
        $account = $this->makeAccount($this->makeDiscount(10));
        $product = $this->makeProduct();
        AccountProductDiscount::factory()->withoutDiscount()->create(['account_id' => $account->id, 'product_id' => $product->id]);

        $result = $this->totals($account, [[$product, ['EA' => 3]]]);
        $line = $result['items'][$product->id]['data']['EA'];

        $this->assertEquals(300, $line['discounted']);
        $this->assertSame('0', $line['discount']);
        $this->assertSame(LineDiscounts::PRODUCT, $line['discount_source']);
        $this->assertEquals(300, $result['grand_total']);
    }

    public function test_no_account_discount_and_no_product_discount_means_no_discount(): void
    {
        $account = $this->makeAccount();
        $product = $this->makeProduct(33.3333);

        $result = $this->totals($account, [[$product, ['EA' => 3]]]);
        $line = $result['items'][$product->id]['data']['EA'];

        $this->assertNull($line['discount_source']);
        $this->assertSame('0', $line['discount']);
        $this->assertSame($line['total'], $line['discounted']);
        $this->assertSame($result['total'], $result['grand_total']);
    }

    public function test_an_account_discount_of_zero_percent_counts_as_none(): void
    {
        $account = $this->makeAccount($this->makeDiscount(0, 0, 0));
        $product = $this->makeProduct();

        $line = $this->totals($account, [[$product, ['EA' => 3]]])['items'][$product->id]['data']['EA'];

        $this->assertNull($line['discount_source']);
        $this->assertEquals(300, $line['discounted']);
    }

    public function test_a_deleted_product_discount_or_another_accounts_one_is_not_used(): void
    {
        $account = $this->makeAccount($this->makeDiscount(10));
        $other = $this->makeAccount();
        $deleted = $this->makeProduct();
        $elsewhere = $this->makeProduct();
        AccountProductDiscount::factory()->create(['account_id' => $account->id, 'product_id' => $deleted->id, 'discount_1' => 50])->delete();
        AccountProductDiscount::factory()->create(['account_id' => $other->id, 'product_id' => $elsewhere->id, 'discount_1' => 50]);

        $result = $this->totals($account, [[$deleted, ['EA' => 1]], [$elsewhere, ['EA' => 1]]]);

        $this->assertEquals(90, $result['items'][$deleted->id]['data']['EA']['discounted']);
        $this->assertEquals(90, $result['items'][$elsewhere->id]['data']['EA']['discounted']);
        $this->assertSame(LineDiscounts::ACCOUNT, $result['items'][$deleted->id]['data']['EA']['discount_source']);
    }

    /**
     * A discounted line is rounded to the centavo, as it is stored, so the order total is the sum
     * of what the lines show: 99.99 less 10% then 5% is 85.49145, kept as 85.49.
     */
    public function test_a_discounted_line_is_rounded_to_the_centavo(): void
    {
        $account = $this->makeAccount($this->makeDiscount(10, 5));
        $product = $this->makeProduct(33.33);

        $result = $this->totals($account, [[$product, ['EA' => 3]]]);

        $this->assertSame(85.49, $result['items'][$product->id]['data']['EA']['discounted']);
        $this->assertSame(85.49, $result['grand_total']);
    }

    public function test_the_order_screen_shows_the_per_line_discount_total(): void
    {
        $account = $this->makeAccount($this->makeDiscount(10));
        $own = $this->makeProduct();
        $fallback = $this->makeProduct();
        AccountProductDiscount::factory()->create(['account_id' => $account->id, 'product_id' => $own->id, 'discount_1' => 5]);

        $user = User::factory()->create();
        AccountLogin::factory()->create(['user_id' => $user->id, 'account_id' => $account->id, 'time_out' => null]);
        $this->actingAs($user);

        Livewire::test(SalesOrderTotal::class)
            ->call('getTotal', [$own->id => ['EA' => 3], $fallback->id => ['EA' => 2]])
            ->assertSet('total', '500.00')
            ->assertSet('grand_total', '465.00')
            ->assertSee('product discount')
            ->assertSee('account discount')
            ->assertSee('5%');
    }

    /**
     * The order page shows the discount each line was given when it was saved, a dash for a line
     * saved before discounts were taken per line, and the amount taken off the whole order.
     */
    public function test_the_order_page_shows_each_lines_stored_discount_and_the_amount_taken_off(): void
    {
        Queue::fake();
        Config::set('maintenance.enabled', false);
        Config::set('maintenance.starts_at', null);

        $user = User::factory()->create(['status' => 'active']);
        $user->givePermissionTo(Permission::firstOrCreate(
            ['name' => 'sales order access', 'guard_name' => 'web'],
            ['module' => 'sales order', 'description' => 'sales order access']
        ));
        $login = AccountLogin::factory()->create(['user_id' => $user->id, 'account_id' => $this->makeAccount($this->makeDiscount(10))->id]);
        $sales_order = SalesOrder::factory()->create([
            'account_login_id' => $login->id,
            'total_sales'      => 500,
            'grand_total'      => 456.5,
            'reference'        => 'SO123',
            'upload_status'    => 1,
        ]);

        $discounted = SalesOrderProduct::create(['sales_order_id' => $sales_order->id, 'product_id' => $this->makeProduct()->id, 'part' => 1, 'total_quantity' => 3, 'total_sales' => 300]);
        SalesOrderProductUom::create([
            'sales_order_product_id' => $discounted->id, 'uom' => 'EA', 'quantity' => 3, 'uom_total' => 300, 'uom_total_less_disc' => 256.5,
            'discount_source' => LineDiscounts::PRODUCT, 'discount_1' => 10, 'discount_2' => 5,
        ]);
        $old = SalesOrderProduct::create(['sales_order_id' => $sales_order->id, 'product_id' => $this->makeProduct()->id, 'part' => 1, 'total_quantity' => 2, 'total_sales' => 200]);
        SalesOrderProductUom::create(['sales_order_product_id' => $old->id, 'uom' => 'EA', 'quantity' => 2, 'uom_total' => 200, 'uom_total_less_disc' => 200]);

        $this->actingAs($user)
            ->get(route('sales-order.show', $sales_order->id))
            ->assertOk()
            ->assertSeeInOrder(['Line Discount', '10% + 5%', 'product discount', '256.50'])
            ->assertSeeInOrder(['200.00', '-', '200.00'])
            ->assertSeeInOrder(['Discount', '43.50', 'Total Less Discount', '456.50']);
    }

    public function test_labels_read_as_percentages(): void
    {
        $this->assertSame('0', LineDiscounts::label([0.0, 0.0, 0.0]));
        $this->assertSame('12.5%', LineDiscounts::label([12.5, 0.0, 0.0]));
        $this->assertSame('10% + 2.25%', LineDiscounts::label([10.0, 0.0, 2.25]));
        $this->assertSame([0.0, 0.0, 5.0], LineDiscounts::steps(null, -3, '5'));
    }
}
