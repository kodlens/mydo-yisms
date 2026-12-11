<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Staff\StaffYouthProfileController;
use App\Models\YouthProfile;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Youth profiles in the admin console: listing, approval and rejection work as in
 * the staff console; admins can also reset a youth's password.
 */
class AdminYouthProfileController extends StaffYouthProfileController
{
    protected function page(string $name): string
    {
        return "admin/youth-profiles/admin-{$name}";
    }

    public function changePassword(Request $req, $id)
    {
        $req->validate([
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $youth = YouthProfile::findOrFail($id);
        $youth->password = Hash::make($req->password);
        $youth->save();

        ActivityLogger::log(
            'password_change',
            "Changed password for youth profile: {$youth->fname} {$youth->lname} (Ref: {$youth->reference_code})",
            $youth,
            null,
            null,
            ['youth_profile_id' => $youth->id, 'reference_code' => $youth->reference_code]
        );

        return response()->json([
            'status' => 'changed',
            'message' => 'Youth profile password changed successfully.',
        ], 200);
    }
}
