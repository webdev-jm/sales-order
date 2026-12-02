<?php

namespace App\Models;

use App\Services\LineDiscounts;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Session;

class SalesOrderProductUom extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * Dynamically set the database connection based on the session.
     */
    public function getConnectionName()
    {
        return Session::get('db_connection', config('database.default')); // Default to 'mysql' if not set
    }

    protected $fillable = [
        'sales_order_product_id',
        'uom',
        'quantity',
        'uom_total',
        'uom_total_less_disc',
        'discount_source',
        'discount_1',
        'discount_2',
        'discount_3',
        'warehouse'
    ];

    protected $casts = [
        'discount_1' => 'float',
        'discount_2' => 'float',
        'discount_3' => 'float',
    ];

    /**
     * The line discount as it was given, "10% + 5%", or "-" for a line without one (every line
     * saved before discounts were taken per line).
     */
    public function discountLabel(): string
    {
        $label = LineDiscounts::label(LineDiscounts::steps($this->discount_1, $this->discount_2, $this->discount_3));

        return $label === '0' ? '-' : $label;
    }

    /**
     * The values a stored line needs from a calculated one: where its discount came from and its
     * three percentages, a 0 kept as empty.
     *
     * @param  array{discount_source?: string|null, discount_steps?: array<int, float>}  $line
     * @return array{discount_source: string|null, discount_1: float|null, discount_2: float|null, discount_3: float|null}
     */
    public static function discountColumns(array $line): array
    {
        $steps = $line['discount_steps'] ?? [];

        return [
            'discount_source' => $line['discount_source'] ?? null,
            'discount_1'      => !empty($steps[0]) ? (float) $steps[0] : null,
            'discount_2'      => !empty($steps[1]) ? (float) $steps[1] : null,
            'discount_3'      => !empty($steps[2]) ? (float) $steps[2] : null,
        ];
    }
}

