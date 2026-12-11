<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Staff\StaffReportController;

/**
 * Reports in the admin console: the same analytics, export and printable
 * cash incentive recipients list as the staff console, rendered with admin pages.
 */
class AdminReportController extends StaffReportController
{
    protected function page(string $name): string
    {
        return "admin/reports/admin-{$name}";
    }
}
