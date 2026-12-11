<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Staff\StaffSkOfficialController;

/**
 * SK Official accounts in the admin console: same rules as the staff console,
 * rendered with the admin page.
 */
class AdminSkOfficialController extends StaffSkOfficialController
{
    protected function page(string $name): string
    {
        return "admin/sk-officials/admin-{$name}";
    }
}
