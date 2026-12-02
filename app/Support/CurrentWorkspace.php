<?php

namespace App\Support;

use App\Models\Workspace;

/** The signed-in admin's workspace. Every admin list is limited to it. */
class CurrentWorkspace
{
    public static function id(): int
    {
        return (int) (auth()->user()?->workspace_id ?? Workspace::main()->id);
    }
}
