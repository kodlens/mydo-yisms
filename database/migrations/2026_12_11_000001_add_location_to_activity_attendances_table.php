<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Location captured when a youth self-checks-in by scanning the event QR
     * shown by staff. Null for staff-recorded attendance (qr / manual).
     */
    public function up(): void
    {
        Schema::table('activity_attendances', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('remarks');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            // Reported GPS accuracy radius in meters
            $table->decimal('location_accuracy', 10, 2)->nullable()->after('longitude');
        });
    }

    public function down(): void
    {
        Schema::table('activity_attendances', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'location_accuracy']);
        });
    }
};
