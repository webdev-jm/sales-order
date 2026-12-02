<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAccountProductDiscountRequest;
use App\Http\Requests\UpdateAccountProductDiscountRequest;
use App\Http\Traits\GlobalTrait;
use App\Imports\AccountProductDiscountImport;
use App\Models\Account;
use App\Models\AccountProductDiscount;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Maintenance > Account Product Discounts: a product's own discount for an account, taken off its
 * sales order lines instead of the account's discount.
 */
class AccountProductDiscountController extends Controller
{
    use GlobalTrait;

    public $settings;

    public function __construct()
    {
        $this->settings = $this->getSettings();
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search'));

        $account_product_discounts = AccountProductDiscount::AccountProductDiscountSearch($search, $this->settings->data_per_page);

        return view('pages.account-product-discounts.index')->with([
            'search' => $search,
            'account_product_discounts' => $account_product_discounts,
        ]);
    }

    public function create(): View
    {
        return view('pages.account-product-discounts.create')->with(
            $this->selectOptions(old('account_id'), old('product_id'))
        );
    }

    public function store(StoreAccountProductDiscountRequest $request): RedirectResponse
    {
        $account_product_discount = AccountProductDiscount::create($request->safe()->only([
            'account_id', 'product_id', 'discount_1', 'discount_2', 'discount_3',
        ]));

        activity('create')
            ->performedOn($account_product_discount)
            ->log(':causer.firstname :causer.lastname has created an account product discount for '.$this->describe($account_product_discount));

        return redirect()->route('account-product-discount.index')->with([
            'message_success' => 'The discount for '.$this->describe($account_product_discount).' was created.',
        ]);
    }

    public function edit($id): View
    {
        $account_product_discount = AccountProductDiscount::with(['account', 'product'])->findOrFail($id);

        return view('pages.account-product-discounts.edit')->with([
            'account_product_discount' => $account_product_discount,
        ] + $this->selectOptions(
            old('account_id', $account_product_discount->account_id),
            old('product_id', $account_product_discount->product_id)
        ));
    }

    public function update(UpdateAccountProductDiscountRequest $request, $id): RedirectResponse
    {
        $account_product_discount = AccountProductDiscount::findOrFail($id);

        $old = $account_product_discount->getOriginal();

        $account_product_discount->update($request->safe()->only([
            'account_id', 'product_id', 'discount_1', 'discount_2', 'discount_3',
        ]));

        activity('update')
            ->performedOn($account_product_discount)
            ->withProperties([
                'old' => $old,
                'changes' => $account_product_discount->getChanges(),
            ])
            ->log(':causer.firstname :causer.lastname has updated the account product discount for '.$this->describe($account_product_discount));

        return back()->with([
            'message_success' => 'The discount for '.$this->describe($account_product_discount).' was updated.',
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate([
            'upload_file' => ['required', 'file', 'mimes:xlsx,xls'],
        ], [
            'upload_file.required' => 'Choose the Excel file to upload.',
            'upload_file.mimes'    => 'Upload the Excel format (.xlsx, .xls).',
        ]);

        $import = new AccountProductDiscountImport;
        Excel::import($import, $request->file('upload_file'));

        activity('upload')
            ->withProperties(['saved' => $import->saved, 'skipped' => $import->skipped])
            ->log(':causer.firstname :causer.lastname has uploaded account product discounts.');

        $flash = ['message_success' => $import->saved.' account product '.($import->saved === 1 ? 'discount was' : 'discounts were').' saved.'];

        if ($import->skipped !== []) {
            $flash['message_error'] = count($import->skipped).' '.(count($import->skipped) === 1 ? 'row was' : 'rows were').' not saved: '
                .collect($import->skipped)->take(10)->map(fn (string $reason, int $row) => 'row '.$row.' ('.$reason.')')->implode('; ')
                .(count($import->skipped) > 10 ? '; and more.' : '.');
        }

        return back()->with($flash);
    }

    /**
     * The chosen account and product as the only options of their search boxes, labelled as the
     * searches label them, so a form shown again keeps what was picked.
     *
     * @return array{account_options: array<int, string>, product_options: array<int, string>}
     */
    private function selectOptions(mixed $accountId, mixed $productId): array
    {
        $account = empty($accountId) ? null : Account::find($accountId);
        $product = empty($productId) ? null : Product::find($productId);

        return [
            'account_options' => $account ? [$account->id => '['.$account->account_code.'] '.$account->short_name] : [],
            'product_options' => $product ? [$product->id => '['.$product->stock_code.'] '.$product->description.' '.$product->size] : [],
        ];
    }

    private function describe(AccountProductDiscount $account_product_discount): string
    {
        $account_product_discount->loadMissing(['account', 'product']);

        return '['.($account_product_discount->account->account_code ?? '-').'] '
            .($account_product_discount->product->stock_code ?? '-');
    }
}
