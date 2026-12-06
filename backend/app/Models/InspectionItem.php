<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class InspectionItem extends Model
{
    use BelongsToCompany;

    protected $fillable = ['inspection_id', 'inspection_template_item_id', 'label', 'is_critical', 'result', 'comment'];

    protected function casts(): array
    {
        return ['is_critical' => 'boolean', 'result' => \App\Enums\InspectionResult::class];
    }

    public function photos(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->where('collection', 'inspection_photo');
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }
}
