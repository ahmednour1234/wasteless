<?php 
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // Orders are created after a successful payment → "paid / confirmed".
        static::created(function (Order $order) {
            \App\Jobs\SendOrderStatusPush::dispatch($order->id, 'confirmed')->afterCommit();
        });

        static::updated(function (Order $order) {
            if (! $order->wasChanged('status')) {
                return;
            }

            $status = match ($order->status) {
                'collected', 'delivered' => 'collected',
                'cancelled', 'canceled'  => 'cancelled',
                'expired'                => 'expired',
                'refunded'               => 'refunded',
                default                  => null,
            };

            if ($status) {
                \App\Jobs\SendOrderStatusPush::dispatch($order->id, $status)->afterCommit();
            }
        });
    }
    protected $fillable = [
        'customer_id', 'status', 'sub_total', 'total_discount', 'delivery', 'address', 'phone', 'name',
        'loyalty_discount', 'points_redeemed', 'has_bonus_discount',
        'promo_code_id', 'promo_code', 'promo_type', 'promo_value', 'promo_discount',
        'commission_percentage', 'commission_amount',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function details()
    {
        return $this->hasMany(OrderDetail::class);
    }

    public function transaction()
    {
        return $this->hasOne(Transaction::class);
    }

    public function promoCode()
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function loyaltyTransactions()
    {
        return $this->hasMany(LoyaltyTransaction::class);
    }
}
