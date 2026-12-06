<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\Priority;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property OrderStatus $status
 */
class Order extends Model
{
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'customer_id', 'delivery_address_id', 'pickup_address', 'pickup_latitude', 'pickup_longitude',
        'delivery_address', 'delivery_latitude', 'delivery_longitude', 'delivery_contact_name', 'delivery_contact_phone',
        'package_description', 'cargo_weight_kg', 'quantity', 'requested_delivery_date', 'priority', 'special_instructions',
    ];

    protected $hidden = ['tracking_token'];

    public const SOURCE_STAFF = 'STAFF';

    public const SOURCE_PORTAL = 'PORTAL';

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'priority' => Priority::class,
            'cargo_weight_kg' => 'decimal:2',
            'quantity' => 'integer',
            'requested_delivery_date' => 'date',
            'confirmed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'pickup_latitude' => 'decimal:7', 'pickup_longitude' => 'decimal:7',
            'delivery_latitude' => 'decimal:7', 'delivery_longitude' => 'decimal:7',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function trips(): BelongsToMany
    {
        return $this->belongsToMany(Trip::class, 'trip_orders')->withTimestamps();
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }
}
