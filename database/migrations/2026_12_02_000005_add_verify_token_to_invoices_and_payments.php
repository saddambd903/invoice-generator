<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A secret code printed (as a QR code) on every invoice and payment receipt.
 * Anyone can open /verify/{code} to check the document is real and see its true figures.
 * It is separate from the uid so knowing a verify code never opens the owner's pages.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoices', 'payments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('verify_token', 32)->nullable()->unique();
            });

            DB::table($name)->whereNull('verify_token')->orderBy('id')->each(function ($row) use ($name) {
                DB::table($name)->where('id', $row->id)->update(['verify_token' => Str::random(24)]);
            });
        }
    }

    public function down(): void
    {
        foreach (['invoices', 'payments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropUnique(['verify_token']);
                $table->dropColumn('verify_token');
            });
        }
    }
};
