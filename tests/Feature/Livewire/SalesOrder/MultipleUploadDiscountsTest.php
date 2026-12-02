<?php

namespace Tests\Feature\Livewire\SalesOrder;

use App\Http\Livewire\SalesOrder\Multiple\Summary;
use App\Http\Livewire\SalesOrder\Multiple\Upload;
use App\Models\Account;
use App\Models\AccountLogin;
use App\Models\AccountProductDiscount;
use App\Models\AccountProductReference;
use App\Models\Brand;
use App\Models\Company;
use App\Models\Discount;
use App\Models\PriceCode;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\LineDiscounts;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * The multiple sales order upload finds a sheet SKU by stock code or by the account's own product
 * reference, and prices each line with its own discount.
 */
class MultipleUploadDiscountsTest extends TestCase
{
    use DatabaseTransactions;

    private string $storageRoot;
    private Company $company;
    private Account $account;
    private AccountLogin $accountLogin;
    private Product $referenced;
    private Product $ownDiscount;
    private Product $otherAccounts;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('activitylog.enabled', false);
        Config::set('sales-order.xml_generation_enabled', false);
        Queue::fake();

        /** The upload reads the sheet back from storage_path('app'), so the test gets a storage folder of its own. */
        $this->storageRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sms-upload-discounts-'.uniqid();
        File::ensureDirectoryExists($this->storageRoot.DIRECTORY_SEPARATOR.'app');
        $this->app->useStoragePath($this->storageRoot);
        Config::set('filesystems.disks.local.root', $this->storageRoot.DIRECTORY_SEPARATOR.'app');
        Config::set('filesystems.disks.tmp-for-tests', ['driver' => 'local', 'root' => $this->storageRoot.DIRECTORY_SEPARATOR.'app']);
        Storage::forgetDisk(['local', 'tmp-for-tests']);

        $this->company = Company::factory()->create();

        $discount = Discount::create([
            'company_id'    => $this->company->id,
            'discount_code' => 'T'.random_int(1000, 9999),
            'description'   => 'TEN PERCENT',
            'discount_1'    => 10,
            'discount_2'    => 0,
            'discount_3'    => 0,
        ]);

        $this->account = Account::factory()->create([
            'company_id'         => $this->company->id,
            'price_code'         => 'A',
            'line_discount_code' => null,
            'sales_order_uom'    => null,
            'discount_id'        => $discount->id,
            'po_process_date'    => null,
            'po_prefix'          => null,
        ]);
        $other = Account::factory()->create(['company_id' => $this->company->id]);

        $user = User::factory()->create();
        $this->accountLogin = AccountLogin::factory()->create([
            'user_id'    => $user->id,
            'account_id' => $this->account->id,
            'time_out'   => null,
        ]);
        $this->accountLogin->load('account');
        $this->actingAs($user);

        $this->referenced = $this->makeProduct();
        $this->ownDiscount = $this->makeProduct();
        $this->otherAccounts = $this->makeProduct();

        AccountProductReference::create(['account_id' => $this->account->id, 'product_id' => $this->referenced->id, 'account_reference' => '0098765431', 'description' => 'Referenced']);
        AccountProductReference::create(['account_id' => $other->id, 'product_id' => $this->otherAccounts->id, 'account_reference' => 'OTHER-REF-77', 'description' => 'Other account']);
        AccountProductDiscount::factory()->create(['account_id' => $this->account->id, 'product_id' => $this->ownDiscount->id, 'discount_1' => 5]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storageRoot);

        parent::tearDown();
    }

    private function makeProduct(): Product
    {
        $product = Product::factory()->create([
            'brand_id'  => Brand::factory()->create(['brand' => 'TEST BRAND'])->id,
            'stock_uom' => 'EA',
            'order_uom' => 'CS',
            'other_uom' => 'BOX',
        ]);

        PriceCode::factory()->create([
            'company_id'    => $this->company->id,
            'product_id'    => $product->id,
            'code'          => 'A',
            'selling_price' => 100,
            'price_basis'   => 'S',
        ]);

        return $product;
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows PO, ship date, ship to, SKU, quantity, UOM, PO value, PAF, instruction
     */
    private function sheet(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray(
            array_merge([['PO NUMBER', 'SHIP DATE', 'SHIP TO', 'SKU', 'QUANTITY', 'UOM', 'PO VALUE', 'PAF', 'SHIPPING INSTRUCTION']], $rows),
            null,
            'A1',
            true
        );

        $path = $this->storageRoot.DIRECTORY_SEPARATOR.'sheet.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return UploadedFile::fake()->createWithContent('discounts-'.uniqid().'.xlsx', file_get_contents($path));
    }

    /**
     * @return \Livewire\Features\SupportTesting\Testable
     */
    private function upload(string $po_number)
    {
        $ship_date = now()->addWeekdays(5)->format('Y-m-d');

        return Livewire::test(Upload::class, ['logged_account' => $this->accountLogin])
            ->set('so_files', [$this->sheet([
                [$po_number, $ship_date, '', 98765431, 2, 'EA', 300, '', ''],
                [$po_number, $ship_date, '', $this->referenced->stock_code, 1, 'EA', 0, '', ''],
                [$po_number, $ship_date, '', $this->ownDiscount->stock_code, 2, 'EA', 200, '', ''],
                [$po_number, $ship_date, '', 'OTHER-REF-77', 4, 'EA', 0, '', ''],
            ])])
            ->call('checkFileData')
            ->assertHasNoErrors();
    }

    public function test_a_sheet_sku_is_found_through_the_accounts_product_reference_and_added_to_its_stock_code_line(): void
    {
        $lines = collect($this->upload('DISC-UPLOAD-1')->get('so_data')['DISC-UPLOAD-1']['lines'])->keyBy('sku_code');

        $line = $lines[$this->referenced->stock_code];
        $this->assertEquals(3, $line['quantity']);
        $this->assertSame('98765431', $line['account_sku']);
        $this->assertEquals(300, $line['total']);
    }

    public function test_another_accounts_reference_is_not_used_and_is_listed_as_not_found(): void
    {
        $data = $this->upload('DISC-UPLOAD-2')->get('so_data')['DISC-UPLOAD-2'];

        $this->assertNotContains($this->otherAccounts->stock_code, array_column($data['lines'], 'sku_code'));
        $this->assertContains([
            'stock_code' => 'OTHER-REF-77',
            'reason'     => 'SKU not found in the product catalog or in this account\'s product references.',
        ], $data['warnings']);
    }

    public function test_each_line_gets_its_product_discount_or_the_account_discount(): void
    {
        $component = $this->upload('DISC-UPLOAD-3');
        $lines = collect($component->get('so_data')['DISC-UPLOAD-3']['lines'])->keyBy('sku_code');

        $this->assertEquals(270, $lines[$this->referenced->stock_code]['total_less_discount']);
        $this->assertSame('10%', $lines[$this->referenced->stock_code]['line_discount']);
        $this->assertSame(LineDiscounts::ACCOUNT, $lines[$this->referenced->stock_code]['discount_source']);
        $this->assertEquals(190, $lines[$this->ownDiscount->stock_code]['total_less_discount']);
        $this->assertSame(LineDiscounts::PRODUCT, $lines[$this->ownDiscount->stock_code]['discount_source']);

        $component->assertSee('account SKU 98765431')
            ->assertSee('product discount')
            ->assertSee('460.00');
    }

    public function test_saving_stores_the_line_discounts_and_the_sum_of_the_lines_as_the_grand_total(): void
    {
        $this->upload('DISC-UPLOAD-4')
            ->call('saveSalesOrder', 'draft', 'DISC-UPLOAD-4')
            ->assertSet('err_data', null);

        $sales_order = SalesOrder::where('po_number', 'DISC-UPLOAD-4')->firstOrFail();
        $this->assertEquals(500, $sales_order->total_sales);
        $this->assertEquals(460, $sales_order->grand_total);

        $uoms = $sales_order->order_products()->with('product_uoms')->get()->keyBy('product_id')->map(fn ($order_product) => $order_product->product_uoms->first());

        $referenced = $uoms[$this->referenced->id];
        $this->assertEquals(270, $referenced->uom_total_less_disc);
        $this->assertSame(LineDiscounts::ACCOUNT, $referenced->discount_source);
        $this->assertSame(10.0, $referenced->discount_1);
        $this->assertNull($referenced->discount_2);
        $this->assertSame('10%', $referenced->discountLabel());

        $own = $uoms[$this->ownDiscount->id];
        $this->assertEquals(190, $own->uom_total_less_disc);
        $this->assertSame(LineDiscounts::PRODUCT, $own->discount_source);
        $this->assertSame(5.0, $own->discount_1);
    }

    /**
     * The summary used to take the account discount off again after the lines had it.
     */
    public function test_the_summary_net_amount_is_the_sum_of_the_discounted_lines(): void
    {
        $so_data = $this->upload('DISC-UPLOAD-5')->get('so_data');

        Livewire::test(Summary::class)
            ->call('getSoData', $so_data, $this->accountLogin->toArray())
            ->assertSet('grand_total.amount', 500)
            ->assertSet('grand_total.net_amount', 460);
    }
}
