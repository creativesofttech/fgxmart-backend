<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->string('base', 3);
            $table->string('quote', 3);
            $table->decimal('rate', 20, 12);
            $table->date('rate_date');
            $table->timestamp('fetched_at');
            $table->timestamps();
            $table->unique(['base', 'quote']);
        });
        Schema::table('orders', function (Blueprint $table) {
            // Existing order totals were displayed in USD and remain unchanged.
            $table->string('currency', 3)->default('USD');
            $table->string('source_currency', 3)->nullable();
            $table->decimal('exchange_rate', 20, 12)->nullable();
            $table->date('exchange_rate_date')->nullable();
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('source_price_inr', 12, 2)->nullable();
            $table->json('options')->nullable();
            $table->string('sku')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn(['source_price_inr', 'options', 'sku']));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['currency', 'source_currency', 'exchange_rate', 'exchange_rate_date']));
        Schema::dropIfExists('exchange_rates');
    }
};
