<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class InspectionTemplateItem extends Model
{
    use BelongsToCompany;

    protected $fillable = ['inspection_template_id', 'label', 'description', 'is_critical', 'requires_photo_on_fail', 'sort_order'];

    protected function casts(): array
    {
        return ['is_critical' => 'boolean', 'requires_photo_on_fail' => 'boolean'];
    }
}
