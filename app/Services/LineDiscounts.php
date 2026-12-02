<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountProductDiscount;

/**
 * The discount each sales order line gets, taken off the line rather than off the order total:
 *
 * 1. the product's own discount for the account (Maintenance > Account Product Discounts), when one
 *    is kept, even one with no percentage, which means no discount for that product;
 * 2. otherwise the account's discount (its discount code, discount 1 to 3);
 * 3. otherwise none.
 *
 * Up to three percentages, each taken off what the one before left. The XML sent to SYSPRO is not
 * changed by this: it still carries the header trade discounts of SoXmlTrait::getTradeDiscounts().
 */
class LineDiscounts
{
    public const PRODUCT = 'product';

    public const ACCOUNT = 'account';

    /**
     * Each product's discount for the account.
     *
     * @param  array<int, int|string>  $productIds
     * @return array<int, array{source: string|null, steps: array{0: float, 1: float, 2: float}}>
     */
    public function for(Account $account, array $productIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $productIds)));

        $own = $account->exists && $ids !== []
            ? AccountProductDiscount::where('account_id', $account->id)->whereIn('product_id', $ids)->get()->keyBy('product_id')
            : collect();

        $accountSteps = self::accountSteps($account);
        $discounts = [];

        foreach ($ids as $id) {
            $row = $own->get($id);

            if ($row !== null) {
                $discounts[$id] = ['source' => self::PRODUCT, 'steps' => $row->steps()];
            } elseif (self::takesOff($accountSteps)) {
                $discounts[$id] = ['source' => self::ACCOUNT, 'steps' => $accountSteps];
            } else {
                $discounts[$id] = ['source' => null, 'steps' => self::none()];
            }
        }

        return $discounts;
    }

    /**
     * The account's discount 1 to 3, from its discount code.
     *
     * @return array{0: float, 1: float, 2: float}
     */
    public static function accountSteps(Account $account): array
    {
        $discount = $account->discount;

        if (empty($discount)) {
            return self::none();
        }

        return self::steps($discount->discount_1, $discount->discount_2, $discount->discount_3);
    }

    /**
     * Three percentages as floats, with a blank or negative one counted as 0.
     *
     * @return array{0: float, 1: float, 2: float}
     */
    public static function steps(mixed $first, mixed $second, mixed $third): array
    {
        return array_map(fn ($percent): float => max(0.0, (float) $percent), [$first, $second, $third]);
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    public static function none(): array
    {
        return [0.0, 0.0, 0.0];
    }

    /**
     * Whether any of the percentages takes something off.
     *
     * @param  array<int, float>  $steps
     */
    public static function takesOff(array $steps): bool
    {
        foreach ($steps as $percent) {
            if ($percent > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * An amount less each percentage in turn. A discounted amount is rounded to the centavo, as a
     * line is stored, so the order total is the sum of its lines; an amount with no discount is
     * returned unchanged.
     *
     * @param  array<int, float>  $steps
     */
    public static function apply(float $amount, array $steps): float
    {
        if (!self::takesOff($steps)) {
            return $amount;
        }

        foreach ($steps as $percent) {
            if ($percent > 0) {
                $amount *= (100 - $percent) / 100;
            }
        }

        return round($amount, 2);
    }

    /**
     * The percentages as people read them, "10% + 5%", or "0" for none (the value SMS has always
     * shown for a line without a discount).
     *
     * @param  array<int, float>  $steps
     */
    public static function label(array $steps): string
    {
        $parts = [];

        foreach ($steps as $percent) {
            if ($percent > 0) {
                $parts[] = rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.') . '%';
            }
        }

        return $parts === [] ? '0' : implode(' + ', $parts);
    }
}
