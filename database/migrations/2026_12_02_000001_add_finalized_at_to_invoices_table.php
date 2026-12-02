<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Draft / final invoices.
 * finalized_at = null  → draft: can be edited or deleted at any time.
 * finalized_at = a time → final: can be edited or deleted for Invoice::LOCK_AFTER_DAYS days after that, then locks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('finalized_at')->nullable()->after('comment');
        });

        // Every invoice saved before drafts existed is final, and keeps the lock it already had (created + 5 days).
        DB::table('invoices')->whereNull('finalized_at')->update(['finalized_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('finalized_at');
        });
    }
};
