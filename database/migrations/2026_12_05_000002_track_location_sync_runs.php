<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('location_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requested_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('status')->default('queued')->index();
            $table->string('message')->default('Waiting for the background scheduler.');
            $table->unsignedInteger('processed_pages')->default(0);
            $table->unsignedInteger('estimated_total_pages')->default(1);
            $table->unsignedInteger('countries_total')->default(0);
            $table->unsignedInteger('countries_processed')->default(0);
            $table->unsignedInteger('zipcodes_processed')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
        DB::table('permissions')->insertOrIgnore(['slug' => 'countries.sync', 'name' => 'Countries Sync from Logistics', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('location_sync_runs');
        $id = DB::table('permissions')->where('slug', 'countries.sync')->value('id');
        if ($id) {
            DB::table('permission_role')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
