<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Let an in-flight snapshot finish, then prevent all sync writers during repair.
        Cache::lock('logistics-location-sync', 3600)->block(600, function () {
            if (collect(Schema::getIndexes('zipcodes'))->contains(fn ($index) => $index['unique'] && $index['columns'] === ['logistics_zipcode_id'])) {
                return;
            }

            if (! Schema::hasTable('zipcode_sync_duplicate_archive')) {
                Schema::create('zipcode_sync_duplicate_archive', function (Blueprint $table) {
                    $table->unsignedBigInteger('id')->primary();
                    $table->unsignedBigInteger('logistics_zipcode_id');
                    $table->unsignedBigInteger('country_id');
                    $table->string('zipcode', 20);
                    $table->string('area');
                    $table->boolean('is_metro');
                    $table->boolean('is_active');
                    $table->timestamp('synced_at')->nullable();
                    $table->timestamps();
                });
            }
            if (! Schema::hasTable('zipcode_sync_repair_keep')) {
                Schema::create('zipcode_sync_repair_keep', fn (Blueprint $table) => $table->unsignedBigInteger('id')->primary());
            }

            DB::transaction(function () {
                $columns = ['id', 'logistics_zipcode_id', 'country_id', 'zipcode', 'area', 'is_metro', 'is_active', 'synced_at', 'created_at', 'updated_at'];
                // Preserve a full copy before deleting any duplicate rows. Retry-safe by ID.
                DB::table('zipcode_sync_duplicate_archive')->insertUsing($columns,
                    DB::table('zipcodes')->select(array_map(fn ($column) => 'zipcodes.'.$column, $columns))
                        ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('zipcode_sync_duplicate_archive as archived')->whereColumn('archived.id', 'zipcodes.id')));
                DB::table('zipcode_sync_repair_keep')->delete();
                // Latest active copy wins; retain the latest inactive copy when no active copy exists.
                DB::table('zipcode_sync_repair_keep')->insertUsing(['id'], DB::table('zipcodes')
                    ->selectRaw('COALESCE(MAX(CASE WHEN is_active = 1 THEN id END), MAX(id)) as id')
                    ->groupBy('logistics_zipcode_id'));
                DB::table('zipcodes')->whereNotIn('id', DB::table('zipcode_sync_repair_keep')->select('id'))->delete();
            });
            Schema::table('zipcodes', fn (Blueprint $table) => $table->unique('logistics_zipcode_id', 'zipcodes_logistics_zipcode_id_unique'));
            Schema::dropIfExists('zipcode_sync_repair_keep');
        });
    }

    public function down(): void
    {
        // Keep the identity constraint and recovery archive; rollback must not recreate duplicates.
    }
};
