<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DocumentVersionStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentVersion extends Model
{
    use BelongsToCompany;

    protected $fillable = ['document_id', 'version', 'number', 'issue_date', 'expiry_date', 'file_path', 'original_name', 'mime_type', 'size'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return [
            'status' => DocumentVersionStatus::class,
            'issue_date' => 'date',
            'expiry_date' => 'date',
            'reviewed_at' => 'datetime',
            'size' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
