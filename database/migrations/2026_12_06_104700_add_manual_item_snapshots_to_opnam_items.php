<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opnam_items', function (Blueprint $table) {
            $table->foreignId('tariff_id')->nullable()->change();
            $table->string('work_category_name')->nullable();
            $table->string('work_type_name')->nullable();
            $table->string('material_spec_name')->nullable();
            $table->string('unit_name')->nullable();
        });

        DB::table('opnam_items')
            ->join('tariffs', 'opnam_items.tariff_id', '=', 'tariffs.id')
            ->join('material_specs', 'tariffs.material_spec_id', '=', 'material_specs.id')
            ->join('work_types', 'material_specs.work_type_id', '=', 'work_types.id')
            ->join('work_categories', 'work_types.work_category_id', '=', 'work_categories.id')
            ->join('units', 'tariffs.unit_id', '=', 'units.id')
            ->select([
                'opnam_items.id as item_id',
                'work_categories.name as category_name',
                'work_types.name as type_name',
                'material_specs.name as material_name',
                'units.name as unit_name',
            ])
            ->orderBy('opnam_items.id')
            ->chunk(200, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('opnam_items')
                        ->where('id', $row->item_id)
                        ->update([
                            'work_category_name' => $row->category_name,
                            'work_type_name' => $row->type_name,
                            'material_spec_name' => $row->material_name,
                            'unit_name' => $row->unit_name,
                        ]);
                }
            });
    }

    public function down(): void
    {
        if (DB::table('opnam_items')->whereNull('tariff_id')->exists()) {
            throw new RuntimeException(
                'Rollback dibatalkan: opnam_items memuat item manual tanpa tariff_id.'
            );
        }

        Schema::table('opnam_items', function (Blueprint $table) {
            $table->dropColumn([
                'work_category_name',
                'work_type_name',
                'material_spec_name',
                'unit_name',
            ]);
            $table->foreignId('tariff_id')->nullable(false)->change();
        });
    }
};
