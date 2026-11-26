<?php

namespace App\Policies;

use App\Enums\PermissionEnum;
use App\Models\AuditEvent;
use App\Models\User;

class AuditEventPolicy
{
    /**
     * The trail is readable and never writable.
     *
     * There is deliberately no create, update or delete ability to grant: rows are
     * written by the service layer as a side effect of the change they describe,
     * and the model refuses an edit even if a future route tried one.
     */
    public function viewAny(User $user): bool
    {
        return $user->can(PermissionEnum::AUDIT_VIEW->value);
    }

    public function view(User $user, AuditEvent $auditEvent): bool
    {
        return $user->can(PermissionEnum::AUDIT_VIEW->value);
    }
}
