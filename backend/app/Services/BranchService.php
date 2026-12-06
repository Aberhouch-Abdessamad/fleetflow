<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Branch;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

final class BranchService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param  array<string, mixed>  $data */
    public function create(array $data): Branch
    {
        return DB::transaction(function () use ($data) {
            $branch = new Branch($data);
            $branch->code = strtoupper((string) $data['code']);
            $this->ensureSingleHeadquarters($branch);
            $branch->save();

            $this->audit->log('branch.created', $branch, new: $branch->only(['name', 'code', 'is_headquarters']));

            return $branch;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Branch $branch, array $data): Branch
    {
        return DB::transaction(function () use ($branch, $data) {
            $original = $branch->getAttributes();
            $branch->fill($data);

            if (isset($data['code'])) {
                $branch->code = strtoupper((string) $data['code']);
            }

            $this->ensureSingleHeadquarters($branch);
            $branch->save();

            $this->audit->logChanges('branch.updated', $branch, $original);

            return $branch;
        });
    }

    public function delete(Branch $branch): void
    {
        if ($branch->users()->exists() || $branch->departments()->exists()) {
            throw new BusinessRuleException(
                'This branch still has users or departments. Reassign them or deactivate the branch instead.',
                'BRANCH_IN_USE',
            );
        }

        $this->audit->log('branch.deleted', $branch, old: $branch->only(['name', 'code']));
        $branch->delete();
    }

    /** Only one headquarters per company: demote the previous one. */
    private function ensureSingleHeadquarters(Branch $branch): void
    {
        if (! $branch->is_headquarters) {
            return;
        }

        Branch::query()
            ->where('is_headquarters', true)
            ->when($branch->exists, fn ($q) => $q->whereKeyNot($branch->getKey()))
            ->lockForUpdate()
            ->update(['is_headquarters' => false]);
    }
}
