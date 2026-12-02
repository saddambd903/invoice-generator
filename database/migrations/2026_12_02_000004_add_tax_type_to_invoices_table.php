<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tax can be a % (charged on subtotal − discount) or a fixed amount, like the discount.
 * tax_rate holds what was typed: the % or the amount, so it needs room for a full money value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('tax_type', 7)->default('percent')->after('tax_label'); // percent | fixed
            $table->decimal('tax_rate', 14, 2)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('tax_type');
            $table->decimal('tax_rate', 5, 2)->default(0)->change();
        });
    }
};
