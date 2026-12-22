<?php

namespace App\Models;

use Carbon\Carbon;

/**
 * A carcass's grade can be changed for config('grading.edit_minutes') after it is first graded.
 * After that it is locked until an approver or an IT user reopens it, which gives another
 * edit_minutes. Approvers and IT users are listed by username in config/grading.php.
 */
class GradingLock
{
    public static function minutes(): int
    {
        return max(1, (int) config('grading.edit_minutes', 60));
    }

    /**
     * When the grade can no longer be changed, or null while it is not graded yet.
     *
     * @param object $row qa_grading row (first_graded_at, reopened_until)
     */
    public static function closesAt(object $row): ?Carbon
    {
        if (empty($row->first_graded_at)) {
            return null;
        }
        $closes = Carbon::parse($row->first_graded_at)->addMinutes(self::minutes());
        if (! empty($row->reopened_until) && Carbon::parse($row->reopened_until)->greaterThan($closes)) {
            $closes = Carbon::parse($row->reopened_until);
        }

        return $closes;
    }

    public static function isLocked(object $row): bool
    {
        $closes = self::closesAt($row);

        return $closes !== null && now()->greaterThanOrEqualTo($closes);
    }

    public static function isApprover(?string $username): bool
    {
        return self::listed($username, 'grading.approvers');
    }

    public static function isItUser(?string $username): bool
    {
        return self::listed($username, 'grading.it_users');
    }

    /** Approvers and IT users may reopen a locked carcass. */
    public static function canReopen(?string $username): bool
    {
        return self::isApprover($username) || self::isItUser($username);
    }

    private static function listed(?string $username, string $key): bool
    {
        return $username !== null && $username !== ''
            && in_array(strtolower($username), config($key, []), true);
    }
}
