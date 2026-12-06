<?php

declare(strict_types=1);

namespace App\Http\Requests\Fleet;

use App\Enums\DocumentType;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

class DocumentUploadRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $requiresExpiry = DocumentType::tryFrom((string) $this->input('type'))?->requiresExpiry() ?? false;

        return [
            'type' => ['required', Rule::enum(DocumentType::class)],
            'document_id' => ['nullable', 'integer'],
            'title' => ['required_if:type,OTHER', 'nullable', 'string', 'max:150'],
            'number' => ['nullable', 'string', 'max:100'],
            'issue_date' => ['nullable', 'date', 'before_or_equal:today'],
            'expiry_date' => [$requiresExpiry ? 'required' : 'nullable', 'date', 'after_or_equal:issue_date'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ];
    }
}
