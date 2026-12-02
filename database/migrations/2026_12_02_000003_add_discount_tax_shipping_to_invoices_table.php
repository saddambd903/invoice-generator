<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Optional discount, tax and shipping on an invoice.
 * total = subtotal − discount_amount + tax_amount + shipping   (tax is charged on subtotal − discount; shipping is not taxed)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('subtotal', 14, 2)->default(0)->after('currency');              // sum of the item lines
            $table->string('discount_type', 7)->default('fixed')->after('subtotal');        // fixed | percent
            $table->decimal('discount_value', 14, 2)->default(0)->after('discount_type');   // what was typed: an amount or a %
            $table->decimal('discount_amount', 14, 2)->default(0)->after('discount_value'); // the money taken off
            $table->string('tax_label', 20)->nullable()->after('discount_amount');           // e.g. VAT
            $table->decimal('tax_rate', 5, 2)->default(0)->after('tax_label');               // %
            $table->decimal('tax_amount', 14, 2)->default(0)->after('tax_rate');
            $table->decimal('shipping', 14, 2)->default(0)->after('tax_amount');
        });

        // Older invoices had no extras: their subtotal is their total.
        DB::table('invoices')->update(['subtotal' => DB::raw('total')]);
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['subtotal', 'discount_type', 'discount_value', 'discount_amount', 'tax_label', 'tax_rate', 'tax_amount', 'shipping']);
        });
    }
};
