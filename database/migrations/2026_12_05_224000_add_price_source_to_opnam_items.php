<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penambahan di luar ERD (keputusan Pemilik 2026-12-05):
     * OPNAM_ITEMS.price_source = master/manual.
     *
     * Data lama hanya diberi label `master` bila unit_price snapshot memang
     * sama dengan tariffs.price. Kalau ada yang beda, migrasi dihentikan
     * supaya tidak menghukum data historis sebagai berasal dari master.
     */
    public function up(): void
    {
        if (Schema::hasColumn('opnam_items', 'price_source')) {
            return;
        }

        $mismatch = DB::table('opnam_items')
            ->join('tariffs', 'tariffs.id', '=', 'opnam_items.tariff_id')
            ->whereRaw('ABS(opnam_items.unit_price - tariffs.price) > 0.005')
            ->select('opnam_items.id')
            ->get();

        if ($mismatch->isNotEmpty()) {
            throw new RuntimeException(
                'Backfill price_source dihentikan. Item dengan unit_price berbeda dari tariffs.price: '
                .$mismatch->pluck('id')->implode(', ')
            );
        }

        Schema::table('opnam_items', function (Blueprint $table) {
            $table->string('price_source')->default('master');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('opnam_items', 'price_source')) {
            return;
        }

        Schema::table('opnam_items', function (Blueprint $table) {
            $table->dropColumn('price_source');
        });
    }
};
