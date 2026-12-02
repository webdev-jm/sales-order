<?php

namespace App\Models;

use App\Services\LineDiscounts;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Session;

/**
 * One product's discount for one account, taken off each sales order line of that product instead
 * of the account's discount (see LineDiscounts).
 */
class AccountProductDiscount extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'account_id',
        'product_id',
        'discount_1',
        'discount_2',
        'discount_3',
    ];

    protected $casts = [
        'discount_1' => 'float',
        'discount_2' => 'float',
        'discount_3' => 'float',
    ];

    /**
     * Dynamically set the database connection based on the session.
     */
    public function getConnectionName()
    {
        return Session::get('db_connection', config('database.default')); // Default to 'mysql' if not set
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    public function steps(): array
    {
        return LineDiscounts::steps($this->discount_1, $this->discount_2, $this->discount_3);
    }

    /**
     * The discount as people read it, "10% + 5%", or "No discount" for a row with no percentage.
     */
    public function label(): string
    {
        $label = LineDiscounts::label($this->steps());

        return $label === '0' ? 'No discount' : $label;
    }

    public function scopeAccountProductDiscountSearch($query, $search, $limit)
    {
        $query->with(['account', 'product'])->orderBy('id', 'DESC');

        if ($search != '') {
            $query->where(function ($qry) use ($search) {
                $qry->whereHas('account', function ($account) use ($search) {
                    $account->where('account_code', 'like', '%'.$search.'%')
                        ->orWhere('account_name', 'like', '%'.$search.'%')
                        ->orWhere('short_name', 'like', '%'.$search.'%');
                })
                ->orWhereHas('product', function ($product) use ($search) {
                    $product->where('stock_code', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%')
                        ->orWhere('size', 'like', '%'.$search.'%');
                });
            });
        }

        return $query->paginate($limit)->onEachSide(1)->appends(request()->query());
    }
}
