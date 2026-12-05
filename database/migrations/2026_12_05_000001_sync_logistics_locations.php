<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('countries', 'logistics_country_id')) {
            Schema::table('countries', function (Blueprint $table) {
                $table->dropUnique('countries_name_unique');
                $table->string('code', 8)->change();
                $table->unsignedBigInteger('logistics_country_id')->nullable()->unique();
                $table->timestamp('synced_at')->nullable();
            });
        }
        // Preserve manually entered lists for reference; the directory owns the new table.
        if (! Schema::hasTable('legacy_zipcode_lists')) {
            Schema::rename('zipcodes', 'legacy_zipcode_lists');
        }
        if (! Schema::hasTable('zipcodes')) {
            Schema::create('zipcodes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('logistics_zipcode_id')->unique();
                $table->unsignedBigInteger('country_id');
                $table->string('zipcode', 20);
                $table->string('area');
                $table->boolean('is_metro')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamp('synced_at');
                $table->timestamps();
            });
        }
        // Renamed MySQL tables retain constraint names, so use a new FK name.
        if (! Schema::getForeignKeys('zipcodes')) {
            Schema::table('zipcodes', function (Blueprint $table) {
                $table->foreign('country_id', 'directory_zipcodes_country_foreign')->references('id')->on('countries')->restrictOnDelete();
            });
        }
        if (! Schema::hasIndex('zipcodes', ['country_id', 'is_active', 'zipcode'])) {
            Schema::table('zipcodes', function (Blueprint $table) {
                $table->index(['country_id', 'is_active', 'zipcode']);
            });
        }
        // A resumed MySQL CREATE TABLE may have failed before its unique index was added.
        if (! Schema::hasIndex('zipcodes', 'zipcodes_logistics_zipcode_id_unique')) {
            Schema::table('zipcodes', function (Blueprint $table) {
                $table->unique('logistics_zipcode_id');
            });
        }
    }

    public function down(): void
    {
        // Data-preserving migration: restore from a backup for an application rollback.
    }
};
