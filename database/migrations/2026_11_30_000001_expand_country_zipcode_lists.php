<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('zipcodes', function (Blueprint $table) {
            $table->longText('zipcodes')->change();
        });
    }

    public function down(): void
    {
        // Retain the wider column on rollback so existing country lists are not truncated.
    }
};
