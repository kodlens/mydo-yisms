<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Staff\StaffActivityAttendanceController;

/**
 * Attendance management in the admin console. Admins do everything staff can
 * (check-in, self check-in QR, youth directory, manual add/remove, printing);
 * only the Inertia pages differ.
 */
class AdminActivityAttendanceController extends StaffActivityAttendanceController
{
    protected string $actorLabel = 'Administrator';

    protected function page(string $name): string
    {
        return "admin/events-activities/admin-{$name}";
    }
}
