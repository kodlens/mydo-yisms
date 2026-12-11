<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Map pin for the event venue. When set, youth self check-ins must be made
     * within checkin_radius_meters of the pin.
     */
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->decimal('venue_latitude', 10, 7)->nullable()->after('venue_address');
            $table->decimal('venue_longitude', 10, 7)->nullable()->after('venue_latitude');
            $table->unsignedSmallInteger('checkin_radius_meters')->default(200)->after('venue_longitude');
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn(['venue_latitude', 'venue_longitude', 'checkin_radius_meters']);
        });
    }
};
