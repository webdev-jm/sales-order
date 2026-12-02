<?php

namespace App\Imports;

use App\Models\Account;
use App\Models\AccountProductDiscount;
use App\Models\Product;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithStartRow;

/**
 * Account product discounts from a sheet: Account Code, Stock Code, Discount 1, Discount 2,
 * Discount 3, with a header on the first row. A row for a product the account already has
 * replaces its percentages; blank percentages mean no discount for that product.
 */
class AccountProductDiscountImport implements ToCollection, WithStartRow
{
    public int $saved = 0;

    /** @var array<int, string> sheet row number => why it was not saved */
    public array $skipped = [];

    public function startRow(): int
    {
        return 2;
    }

    /**
     * @param Collection<int, Collection<int, mixed>> $rows
     */
    public function collection(Collection $rows): void
    {
        foreach ($rows as $index => $row) {
            $rowNumber = $index + $this->startRow();
            $accountCode = trim((string) ($row[0] ?? ''));
            $stockCode = trim((string) ($row[1] ?? ''));

            if ($accountCode === '' && $stockCode === '') {
                continue;
            }

            $account = $accountCode === '' ? null : Account::where('account_code', $accountCode)->first();
            $product = $stockCode === '' ? null : Product::where('stock_code', $stockCode)->first();

            if (empty($account)) {
                $this->skipped[$rowNumber] = 'account code "'.$accountCode.'" was not found';
                continue;
            }

            if (empty($product)) {
                $this->skipped[$rowNumber] = 'stock code "'.$stockCode.'" was not found';
                continue;
            }

            $percentages = [];
            foreach ([2 => 'discount_1', 3 => 'discount_2', 4 => 'discount_3'] as $column => $field) {
                $value = trim((string) ($row[$column] ?? ''));

                if ($value !== '' && (!is_numeric($value) || $value < 0 || $value > 100)) {
                    $this->skipped[$rowNumber] = str_replace('_', ' ', $field).' "'.$value.'" is not a percentage from 0 to 100';
                    continue 2;
                }

                $percentages[$field] = $value === '' ? null : (float) $value;
            }

            AccountProductDiscount::updateOrCreate(
                ['account_id' => $account->id, 'product_id' => $product->id],
                $percentages
            );

            $this->saved++;
        }
    }
}
