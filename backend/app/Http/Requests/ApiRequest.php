<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base request: authorisation is handled by policies in the controllers,
 * so requests only validate input.
 */
abstract class ApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Laravel only marks PATCH partial; PUT updates in this API are partial too. */
    protected function isUpdate(): bool
    {
        return in_array($this->method(), ['PUT', 'PATCH'], true);
    }

    /**
     * Rule objects such as Rule::unique() / Rule::in() implement Stringable but
     * are not plain strings, so the variadic has to accept both.
     *
     * @return list<string|\Stringable>
     */
    protected function sometimesOnUpdate(string|\Stringable ...$rules): array
    {
        $rules = array_map(static fn ($rule) => $rule instanceof \Stringable && ! is_string($rule) ? (string) $rule : $rule, $rules);

        return $this->isUpdate() ? ['sometimes', ...$rules] : $rules;
    }
}
