<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Record who rejected a youth registration and when, the way approved_by/approved_at
 * already do for approvals, so the registration status report can show both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('youth_profiles', function (Blueprint $table) {
            $table->foreignId('rejected_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->dateTime('rejected_at')->nullable()->after('rejected_by');
        });

        // Backfill existing rejections from the audit log (latest rejection wins);
        // fall back to the row's last update when no log entry exists.
        $rejected = DB::table('youth_profiles')->where('status', 'rejected')->get(['id', 'updated_at']);

        foreach ($rejected as $profile) {
            $log = DB::table('activity_logs')
                ->where('action', 'youth_profile.rejected')
                ->where('subject_id', $profile->id)
                ->where('subject_type', 'like', '%YouthProfile')
                ->orderByDesc('created_at')
                ->first(['user_id', 'created_at']);

            DB::table('youth_profiles')->where('id', $profile->id)->update([
                'rejected_by' => $log?->user_id,
                'rejected_at' => $log?->created_at ?? $profile->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('youth_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn('rejected_at');
        });
    }
};
