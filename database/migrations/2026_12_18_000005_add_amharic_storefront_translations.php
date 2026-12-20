<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('name_am')->nullable()->after('name');
            $table->text('description_am')->nullable()->after('description');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('name_am')->nullable()->after('name');
            $table->string('short_description_am', 500)->nullable()->after('short_description');
            $table->longText('description_am')->nullable()->after('description');
            $table->json('occasions_am')->nullable()->after('occasions');
        });

        Schema::table('product_attributes', function (Blueprint $table) {
            $table->string('name_am')->nullable()->after('name');
        });

        Schema::table('product_attribute_options', function (Blueprint $table) {
            $table->string('label_am')->nullable()->after('label');
        });

        Schema::table('surprise_packages', function (Blueprint $table) {
            $table->string('name_am')->nullable()->after('name');
            $table->string('tagline_am')->nullable()->after('tagline');
            $table->text('description_am')->nullable()->after('description');
            $table->json('included_services_am')->nullable()->after('included_services');
        });

        Schema::table('package_addons', function (Blueprint $table) {
            $table->string('name_am')->nullable()->after('name');
            $table->text('description_am')->nullable()->after('description');
        });

        Schema::table('artists', function (Blueprint $table) {
            $table->string('name_am')->nullable()->after('name');
            $table->string('stage_name_am')->nullable()->after('stage_name');
            $table->text('bio_am')->nullable()->after('bio');
            $table->json('available_services_am')->nullable()->after('available_services');
        });

        Schema::table('occasions', function (Blueprint $table) {
            $table->string('name_am')->nullable()->after('name');
            $table->text('description_am')->nullable()->after('description');
        });

        Schema::table('testimonials_showcases', function (Blueprint $table) {
            $table->string('title_am')->nullable()->after('title');
            $table->string('customer_name_am')->nullable()->after('customer_name');
            $table->string('customer_location_am')->nullable()->after('customer_location');
            $table->string('recipient_city_am')->nullable()->after('recipient_city');
            $table->text('quote_am')->nullable()->after('quote');
        });
    }

    public function down(): void
    {
        Schema::table('testimonials_showcases', function (Blueprint $table) {
            $table->dropColumn(['title_am', 'customer_name_am', 'customer_location_am', 'recipient_city_am', 'quote_am']);
        });

        Schema::table('occasions', function (Blueprint $table) {
            $table->dropColumn(['name_am', 'description_am']);
        });

        Schema::table('artists', function (Blueprint $table) {
            $table->dropColumn(['name_am', 'stage_name_am', 'bio_am', 'available_services_am']);
        });

        Schema::table('package_addons', function (Blueprint $table) {
            $table->dropColumn(['name_am', 'description_am']);
        });

        Schema::table('surprise_packages', function (Blueprint $table) {
            $table->dropColumn(['name_am', 'tagline_am', 'description_am', 'included_services_am']);
        });

        Schema::table('product_attribute_options', function (Blueprint $table) {
            $table->dropColumn('label_am');
        });

        Schema::table('product_attributes', function (Blueprint $table) {
            $table->dropColumn('name_am');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['name_am', 'short_description_am', 'description_am', 'occasions_am']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn(['name_am', 'description_am']);
        });
    }
};
