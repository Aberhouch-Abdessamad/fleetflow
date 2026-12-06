<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Department;
use App\Support\Audit\AuditLogger;

final class DepartmentService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @param  array<string, mixed>  $data */
    public function create(array $data): Department
    {
        $department = new Department($data);
        $department->code = strtoupper((string) $data['code']);
        $department->save();

        $this->audit->log('department.created', $department, new: $department->only(['name', 'code', 'branch_id']));

        return $department;
    }

    /** @param  array<string, mixed>  $data */
    public function update(Department $department, array $data): Department
    {
        $original = $department->getAttributes();
        $department->fill($data);

        if (isset($data['code'])) {
            $department->code = strtoupper((string) $data['code']);
        }

        $department->save();
        $this->audit->logChanges('department.updated', $department, $original);

        return $department;
    }

    public function delete(Department $department): void
    {
        if ($department->users()->exists()) {
            throw new BusinessRuleException(
                'This department still has users. Reassign them or deactivate the department instead.',
                'DEPARTMENT_IN_USE',
            );
        }

        $this->audit->log('department.deleted', $department, old: $department->only(['name', 'code']));
        $department->delete();
    }
}
