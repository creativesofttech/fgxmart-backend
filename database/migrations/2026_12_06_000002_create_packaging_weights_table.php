<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packaging_weights', function (Blueprint $table) {
            $table->id();
            $table->string('cart_weight', 100)->unique();
            $table->decimal('packaging_weight', 8, 3);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packaging_weights');
    }
};
