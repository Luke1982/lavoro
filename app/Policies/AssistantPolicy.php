<?php

namespace App\Policies;

use App\Models\AssistantSpreadsheet;
use App\Models\User;

/**
 * Who may talk to the assistant.
 *
 * Explicit only. Every other policy here lets an admin through on the strength
 * of being an admin; this one does not, because the assistant is being trialled
 * by a named handful and "everyone who administers the system" is not that
 * group — and it grows on its own as people are made admins for other reasons.
 * And only where the customer has the assistant module.
 */
class AssistantPolicy
{
    public function use(User $user): bool
    {
        return self::licensed() && $user->hasExplicitPermission('assistant.use');
    }

    /**
     * An Excel file the assistant made is downloaded by the person it was made
     * for, like their conversations are read by them alone. The file is made
     * with their rights at that moment, so it never holds more than they may read.
     */
    public function download(User $user, AssistantSpreadsheet $spreadsheet): bool
    {
        return $this->use($user) && (int) $spreadsheet->user_id === (int) $user->id;
    }

    public static function licensed(): bool
    {
        return tenancy()->initialized && tenancy()->tenant->hasModule('assistant');
    }
}
