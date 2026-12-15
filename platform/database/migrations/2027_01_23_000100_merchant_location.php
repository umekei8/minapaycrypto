<?php

use App\Services\Locations\Geocoder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where a store is, kept from now on for a future public map of merchants: coordinates found from the
 * address (or set by the merchant), the prefecture, and what the merchant agrees to show on a map.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchants', function (Blueprint $table) {
            $table->string('prefecture', 8)->nullable()->after('postal_code');
            $table->decimal('latitude', 10, 7)->nullable()->after('address');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->string('location_source', 16)->nullable()->after('longitude');   // geocode, manual
            $table->timestamp('location_checked_at')->nullable()->after('location_source');
            $table->boolean('map_listed')->default(false)->after('location_checked_at');
            $table->string('map_description', 200)->nullable()->after('map_listed');
            $table->string('map_hours', 100)->nullable()->after('map_description');
            $table->index(['map_listed', 'prefecture']);
        });
        foreach (DB::table('merchants')->select('id', 'address')->get() as $m) {
            DB::table('merchants')->where('id', $m->id)->update(['prefecture' => Geocoder::prefecture($m->address)]);
        }
    }

    public function down(): void
    {
        Schema::table('merchants', function (Blueprint $table) {
            $table->dropIndex(['map_listed', 'prefecture']);
            $table->dropColumn(['prefecture', 'latitude', 'longitude', 'location_source', 'location_checked_at', 'map_listed', 'map_description', 'map_hours']);
        });
    }
};
