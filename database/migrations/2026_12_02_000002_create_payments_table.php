<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments received later against an invoice (same invoice number, one receipt number per payment).
 * invoices.paid_later caches the sum of an invoice's payments, so "due" and every total stay simple sums.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->char('uid', 26)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('receipt_number', 40);
            $table->date('paid_on');
            $table->decimal('amount', 14, 2);
            $table->string('method', 40)->nullable(); // Cash, bKash, Bank transfer…
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'receipt_number']);
            $table->index(['invoice_id', 'paid_on']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('paid_later', 14, 2)->default(0)->after('now_pay');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('paid_later');
        });
        Schema::dropIfExists('payments');
    }
};
