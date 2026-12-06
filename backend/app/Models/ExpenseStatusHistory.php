<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only approval trail. Tenant scoping comes through the parent expense. */
class ExpenseStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['expense_id', 'from_status', 'to_status', 'user_id', 'notes'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
