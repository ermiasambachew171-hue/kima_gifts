<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('average_rating', 2, 1)->default(0)->after('stock_quantity');
            $table->unsignedInteger('reviews_count')->default(0)->after('average_rating');
        });

        Schema::table('saved_recipients', function (Blueprint $table) {
            $table->string('relationship')->nullable()->after('phone');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('buyer_city')->nullable()->after('buyer_country');
            $table->string('recipient_email')->nullable()->after('recipient_name');
            $table->string('recipient_alternate_phone', 32)->nullable()->after('recipient_phone');
            $table->boolean('is_anonymous')->default(false)->after('occasion_id');
        });
    }

    public function down(): void
    {
        Schema::table('saved_recipients', function (Blueprint $table) {
            $table->dropColumn('relationship');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['buyer_city', 'recipient_email', 'recipient_alternate_phone', 'is_anonymous']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['average_rating', 'reviews_count']);
        });
    }
};
