<?php

namespace Tests\Feature;

use App\Http\Livewire\ConfirmDelete;
use App\Models\Account;
use App\Models\AccountProductDiscount;
use App\Models\Brand;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\SeedsReferenceData;
use Tests\TestCase;

/**
 * Maintenance > Account Product Discounts: adding, editing, uploading and deleting a product's own
 * discount for an account.
 */
class AccountProductDiscountTest extends TestCase
{
    use DatabaseTransactions;
    use SeedsReferenceData;

    private const MIGRATION = '2026_12_02_133404_add_account_product_discount_permissions';

    private const ALL = [
        'account product discount access',
        'account product discount create',
        'account product discount edit',
        'account product discount delete',
    ];

    private Account $account;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('activitylog.enabled', false);
        Config::set('maintenance.enabled', false);
        Config::set('maintenance.starts_at', null);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seedSettings();

        $this->account = Account::factory()->create(['account_code' => 'APD'.random_int(10000, 99999)]);
        $this->product = Product::factory()->create(['brand_id' => Brand::factory()->create()->id]);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function actingAsUser(array $permissions): User
    {
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web'], ['module' => 'Test', 'description' => $permission]);
        }

        $user = User::factory()->create(['status' => 'active', 'password' => Hash::make('secret-123')]);
        $user->givePermissionTo($permissions);
        $this->actingAs($user);

        return $user;
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function sheet(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray(
            array_merge([['ACCOUNT CODE', 'STOCK CODE', 'DISCOUNT 1', 'DISCOUNT 2', 'DISCOUNT 3']], $rows),
            null,
            'A1',
            true
        );

        $path = tempnam(sys_get_temp_dir(), 'apd').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $content = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('discounts.xlsx', $content);
    }

    public function test_the_list_needs_the_access_permission(): void
    {
        $this->actingAsUser([]);

        $this->get(route('account-product-discount.index'))->assertForbidden();
    }

    public function test_the_list_shows_each_discount_and_finds_it_by_account_or_stock_code(): void
    {
        $this->actingAsUser(['account product discount access']);
        AccountProductDiscount::factory()->create(['account_id' => $this->account->id, 'product_id' => $this->product->id, 'discount_1' => 10, 'discount_2' => 5]);

        $this->get(route('account-product-discount.index', ['search' => $this->account->account_code]))
            ->assertOk()
            ->assertSee($this->product->stock_code)
            ->assertSee('10% + 5%');

        $this->get(route('account-product-discount.index', ['search' => $this->product->stock_code]))
            ->assertOk()
            ->assertSee($this->account->account_code);

        $this->get(route('account-product-discount.index', ['search' => 'NO-SUCH-CODE-XYZ']))
            ->assertOk()
            ->assertDontSee($this->product->stock_code)
            ->assertSee('No account product discounts match the search.');
    }

    public function test_a_discount_is_added(): void
    {
        $this->actingAsUser(['account product discount access', 'account product discount create']);

        $this->get(route('account-product-discount.create'))
            ->assertOk()
            ->assertSee('Discount 1 (%)')
            ->assertSee('Leave all three blank for no discount on this product');

        $this->post(route('account-product-discount.store'), [
            'account_id' => $this->account->id,
            'product_id' => $this->product->id,
            'discount_1' => '12.5',
            'discount_2' => '',
            'discount_3' => '2',
        ])->assertRedirect(route('account-product-discount.index'));

        $row = AccountProductDiscount::where('account_id', $this->account->id)->where('product_id', $this->product->id)->firstOrFail();
        $this->assertSame(12.5, $row->discount_1);
        $this->assertNull($row->discount_2);
        $this->assertSame(2.0, $row->discount_3);
    }

    public function test_a_discount_with_no_percentage_is_kept_as_no_discount(): void
    {
        $this->actingAsUser(['account product discount access', 'account product discount create']);

        $this->post(route('account-product-discount.store'), [
            'account_id' => $this->account->id,
            'product_id' => $this->product->id,
        ])->assertSessionHasNoErrors();

        $row = AccountProductDiscount::where('account_id', $this->account->id)->firstOrFail();
        $this->assertSame('No discount', $row->label());
    }

    public function test_adding_needs_the_create_permission(): void
    {
        $this->actingAsUser(['account product discount access']);

        $this->post(route('account-product-discount.store'), [
            'account_id' => $this->account->id,
            'product_id' => $this->product->id,
            'discount_1' => 5,
        ])->assertForbidden();

        $this->assertFalse(AccountProductDiscount::where('account_id', $this->account->id)->exists());
    }

    public function test_a_product_gets_one_discount_per_account_and_percentages_stay_between_0_and_100(): void
    {
        $this->actingAsUser(['account product discount access', 'account product discount create']);
        AccountProductDiscount::factory()->create(['account_id' => $this->account->id, 'product_id' => $this->product->id]);

        $this->post(route('account-product-discount.store'), [
            'account_id' => $this->account->id,
            'product_id' => $this->product->id,
            'discount_1' => 120,
            'discount_2' => -1,
            'discount_3' => 'ten',
        ])->assertSessionHasErrors([
            'product_id' => 'This product already has a discount for this account. Edit that one instead.',
            'discount_1' => 'A discount cannot be above 100%.',
            'discount_2' => 'A discount cannot be below 0%.',
            'discount_3' => 'Enter the discount as a number, for example 10 for 10%.',
        ]);

        $this->assertSame(1, AccountProductDiscount::where('account_id', $this->account->id)->count());
    }

    public function test_a_deleted_discount_does_not_block_adding_the_product_again(): void
    {
        $this->actingAsUser(['account product discount access', 'account product discount create']);
        AccountProductDiscount::factory()->create(['account_id' => $this->account->id, 'product_id' => $this->product->id])->delete();

        $this->post(route('account-product-discount.store'), [
            'account_id' => $this->account->id,
            'product_id' => $this->product->id,
            'discount_1' => 3,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, AccountProductDiscount::where('account_id', $this->account->id)->count());
    }

    public function test_a_discount_is_edited_and_the_form_shows_the_chosen_account_and_product(): void
    {
        $this->actingAsUser(['account product discount access', 'account product discount edit']);
        $row = AccountProductDiscount::factory()->create(['account_id' => $this->account->id, 'product_id' => $this->product->id, 'discount_1' => 10]);

        $this->get(route('account-product-discount.edit', $row->id))
            ->assertOk()
            ->assertSee('['.$this->account->account_code.'] '.$this->account->short_name)
            ->assertSee('['.$this->product->stock_code.']');

        $this->from(route('account-product-discount.edit', $row->id))
            ->post(route('account-product-discount.update', $row->id), [
                'account_id' => $this->account->id,
                'product_id' => $this->product->id,
                'discount_1' => 7,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('account-product-discount.edit', $row->id));

        $this->assertSame(7.0, $row->fresh()->discount_1);
    }

    public function test_an_upload_saves_good_rows_replaces_existing_ones_and_reports_the_rest(): void
    {
        $this->actingAsUser(['account product discount access', 'account product discount create']);
        $second = Product::factory()->create(['brand_id' => Brand::factory()->create()->id]);
        $existing = AccountProductDiscount::factory()->create(['account_id' => $this->account->id, 'product_id' => $second->id, 'discount_1' => 30]);

        $this->post(route('account-product-discount.upload'), [
            'upload_file' => $this->sheet([
                [$this->account->account_code, $this->product->stock_code, 10, 5, null],
                [$this->account->account_code, $second->stock_code, null, null, null],
                ['NO-SUCH-ACCOUNT', $this->product->stock_code, 10, null, null],
                [$this->account->account_code, 'NO-SUCH-SKU', 10, null, null],
                [$this->account->account_code, $this->product->stock_code, 150, null, null],
                [null, null, null, null, null],
            ]),
        ])
            ->assertSessionHas('message_success', '2 account product discounts were saved.')
            ->assertSessionHas('message_error', '3 rows were not saved: row 4 (account code "NO-SUCH-ACCOUNT" was not found); row 5 (stock code "NO-SUCH-SKU" was not found); row 6 (discount 1 "150" is not a percentage from 0 to 100).');

        $first = AccountProductDiscount::where('account_id', $this->account->id)->where('product_id', $this->product->id)->firstOrFail();
        $this->assertSame([10.0, 5.0, 0.0], $first->steps());
        $this->assertSame('No discount', $existing->fresh()->label());
        $this->assertSame(2, AccountProductDiscount::where('account_id', $this->account->id)->count());
    }

    public function test_a_discount_is_deleted_from_the_list_with_the_delete_permission(): void
    {
        $this->actingAsUser(['account product discount delete']);
        $row = AccountProductDiscount::factory()->create(['account_id' => $this->account->id, 'product_id' => $this->product->id]);

        Livewire::test(ConfirmDelete::class)
            ->call('setModel', 'AccountProductDiscount', $row->id)
            ->assertSee('product discount ['.$this->account->account_code.'] '.$this->product->stock_code)
            ->set('password', 'secret-123')
            ->call('submitForm')
            ->assertRedirect('/product-discount');

        $this->assertSoftDeleted('account_product_discounts', ['id' => $row->id]);
    }

    public function test_the_migration_creates_the_permissions_for_superadmin(): void
    {
        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        Permission::whereIn('name', self::ALL)->delete();

        $migration = (fn (string $file) => $this->resolvePath($file))->call(app('migrator'), database_path('migrations/'.self::MIGRATION.'.php'));
        $migration->up();
        $migration->up();

        $superadmin = Role::where('name', 'superadmin')->first();

        foreach (self::ALL as $name) {
            $this->assertSame(1, Permission::where('name', $name)->count(), $name.' was not created once');
            $this->assertTrue($superadmin->hasPermissionTo($name), 'superadmin lacks '.$name);
        }
    }
}
