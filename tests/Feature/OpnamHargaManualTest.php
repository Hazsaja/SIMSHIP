<?php

use App\Models\MaterialSpec;
use App\Models\Billing;
use App\Models\Opnam;
use App\Models\OpnamItem;
use App\Models\Owner;
use App\Models\Ship;
use App\Models\Tariff;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkCategory;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function siapkanDataHargaManual(): array
{
    $admin = User::create([
        'name' => 'Admin Harga', 'username' => 'admin-harga', 'email' => 'admin-harga@example.com',
        'password' => 'password', 'role' => 'admin', 'is_active' => true,
    ]);
    $petugas = User::create([
        'name' => 'Petugas Harga', 'username' => 'petugas-harga', 'email' => 'petugas-harga@example.com',
        'password' => 'password', 'role' => 'petugas', 'is_active' => true,
    ]);
    $owner = Owner::create(['name' => 'Owner Harga']);
    $ship = Ship::create([
        'owner_id' => $owner->id, 'name' => 'KM Harga', 'hull_number' => 'HRG-001', 'jenis_kapal' => 'Ferry',
    ]);
    $category = WorkCategory::create(['name' => 'Kategori Harga']);
    $type = WorkType::create(['work_category_id' => $category->id, 'name' => 'Jenis Harga']);
    $material = MaterialSpec::create(['work_type_id' => $type->id, 'name' => 'Material Harga']);
    $materialDua = MaterialSpec::create(['work_type_id' => $type->id, 'name' => 'Material Dua']);
    $materialTanpaTarif = MaterialSpec::create(['work_type_id' => $type->id, 'name' => 'Material Tanpa Tarif']);
    $unit = Unit::create(['code' => 'M2-HRG', 'name' => 'm²']);
    $unitDua = Unit::create(['code' => 'M-HRG', 'name' => 'm']);
    $tariff = Tariff::create([
        'material_spec_id' => $material->id, 'unit_id' => $unit->id, 'created_by' => $admin->id,
        'price' => 1000, 'effective_from' => '2026-01-01',
    ]);
    $tariffDua = Tariff::create([
        'material_spec_id' => $materialDua->id, 'unit_id' => $unitDua->id, 'created_by' => $admin->id,
        'price' => 2500, 'effective_from' => '2026-01-01',
    ]);

    return compact('admin', 'petugas', 'ship', 'category', 'type', 'material', 'materialDua',
        'materialTanpaTarif', 'unit', 'unitDua', 'tariff', 'tariffDua');
}

function langkahSatuHargaManual(array $data): void
{
    test()->post(route('petugas.opnams.store-step'), [
        'step' => 1,
        'ship_id' => $data['ship']->id,
        'tanggal_opnam' => '2026-06-25',
        'lokasi' => 'Dock 01 — Graving Dock',
    ])->assertRedirect(route('petugas.opnams.create', ['step' => 2]));
}

test('wizard menyimpan harga manual per item sebagai snapshot dengan tariff_id tetap dari master', function () {
    $data = siapkanDataHargaManual();
    $this->actingAs($data['petugas']);
    langkahSatuHargaManual($data);

    $this->get(route('petugas.opnams.create', ['step' => 2]))
        ->assertOk()
        ->assertSee('Sumber Harga', false)
        ->assertSee('items[${i}][price_source]', false)
        ->assertSee('items[${i}][harga_manual]', false)
        ->assertSee('items[${i}][alasan_harga]', false);

    $this->post(route('petugas.opnams.store-step'), [
        'step' => 2,
        'items' => [[
            'uid' => 'manual-1',
            'work_category_id' => $data['category']->id,
            'work_type_id' => $data['type']->id,
            'material_spec_id' => $data['material']->id,
            'unit_id' => $data['unit']->id,
            'volume' => 2,
            'kompleksitas' => 'low',
            'price_source' => 'manual',
            'harga_manual' => '1750.50',
            'alasan_harga' => 'Harga disepakati pemilik.',
            'description' => 'Pekerjaan dengan harga manual',
        ]],
    ])->assertRedirect(route('petugas.opnams.create', ['step' => 3]));

    $this->post(route('petugas.opnams.store-step'), ['step' => 3]);
    $this->post(route('petugas.opnams.store-step'), ['step' => 4]);
    $this->post(route('petugas.opnams.store-step'), ['step' => 5]);

    $opnam = Opnam::firstOrFail();
    $item = OpnamItem::firstOrFail();

    expect($item->price_source)->toBe('manual')
        ->and((float) $item->unit_price)->toBe(1750.5)
        ->and($item->tariff_id)->toBe($data['tariff']->id)
        ->and($item->catatan_tambahan)->toBe('Harga disepakati pemilik.')
        ->and((float) $item->subtotal)->toBe(3501.0)
        ->and((float) $opnam->total_biaya)->toBe(3501.0);
});

dataset('hargaTanpaDuaDesimal', [
    'bilangan bulat' => ['50000', 50000.0],
    'satu desimal' => ['1750.5', 1750.5],
]);

test('harga manual menerima angka tanpa dua desimal', function (string $input, float $tersimpan) {
    $data = siapkanDataHargaManual();
    $this->actingAs($data['petugas']);
    langkahSatuHargaManual($data);

    $this->post(route('petugas.opnams.store-step'), [
        'step' => 2,
        'items' => [[
            'uid' => 'manual-desimal',
            'work_category_id' => $data['category']->id,
            'work_type_id' => $data['type']->id,
            'material_spec_id' => $data['material']->id,
            'unit_id' => $data['unit']->id,
            'volume' => 1,
            'kompleksitas' => 'low',
            'price_source' => 'manual',
            'harga_manual' => $input,
            'alasan_harga' => 'Harga disepakati pemilik.',
            'description' => 'Harga manual tanpa dua desimal',
        ]],
    ])->assertRedirect(route('petugas.opnams.create', ['step' => 3]));

    $this->post(route('petugas.opnams.store-step'), ['step' => 3]);
    $this->post(route('petugas.opnams.store-step'), ['step' => 4]);
    $this->post(route('petugas.opnams.store-step'), ['step' => 5]);

    $item = OpnamItem::firstOrFail();
    expect((float) $item->unit_price)->toBe($tersimpan)
        ->and((float) $item->subtotal)->toBe($tersimpan)
        ->and((float) Opnam::firstOrFail()->total_biaya)->toBe($tersimpan);
})->with('hargaTanpaDuaDesimal');

test('harga manual wajib disertai alasan meski nominal sama dengan tarif master', function () {
    $data = siapkanDataHargaManual();
    $this->actingAs($data['petugas']);
    langkahSatuHargaManual($data);

    $this->post(route('petugas.opnams.store-step'), [
        'step' => 2,
        'items' => [[
            'uid' => 'manual-tanpa-alasan',
            'work_category_id' => $data['category']->id,
            'work_type_id' => $data['type']->id,
            'material_spec_id' => $data['material']->id,
            'unit_id' => $data['unit']->id,
            'volume' => 1,
            'kompleksitas' => 'low',
            'price_source' => 'manual',
            'harga_manual' => '1000.00',
            'description' => 'Tanpa alasan',
        ]],
    ])->assertSessionHasErrors('items.0.alasan_harga');
});


test('harga manual dapat dipakai tanpa tarif untuk data master yang belum memiliki tarif', function () {
    $data = siapkanDataHargaManual();
    $this->actingAs($data['petugas']);
    langkahSatuHargaManual($data);

    $this->post(route('petugas.opnams.store-step'), [
        'step' => 2,
        'items' => [[
            'uid' => 'manual-tanpa-tarif',
            'work_category_id' => $data['category']->id,
            'work_type_id' => $data['type']->id,
            'material_spec_id' => $data['materialTanpaTarif']->id,
            'unit_id' => $data['unit']->id,
            'volume' => 1,
            'kompleksitas' => 'low',
            'price_source' => 'manual',
            'harga_manual' => '500.00',
            'alasan_harga' => 'Tarif belum tersedia.',
            'description' => 'Tanpa tarif master',
        ]],
    ])->assertRedirect(route('petugas.opnams.create', ['step' => 3]));

    $this->post(route('petugas.opnams.store-step'), ['step' => 3]);
    $this->post(route('petugas.opnams.store-step'), ['step' => 4]);
    $this->post(route('petugas.opnams.store-step'), ['step' => 5]);

    $item = OpnamItem::firstOrFail();
    expect($item->tariff_id)->toBeNull()
        ->and($item->price_source)->toBe('manual')
        ->and((float) $item->unit_price)->toBe(500.0)
        ->and((float) $item->subtotal)->toBe(500.0)
        ->and((float) Opnam::firstOrFail()->total_biaya)->toBe(500.0);
});

test('wizard menyimpan atribut manual sebagai snapshot tanpa membuat data master', function () {
    $data = siapkanDataHargaManual();
    $this->actingAs($data['petugas']);
    langkahSatuHargaManual($data);
    $jumlahKategori = WorkCategory::count();
    $jumlahJenis = WorkType::count();
    $jumlahMaterial = MaterialSpec::count();
    $jumlahSatuan = Unit::count();

    $this->post(route('petugas.opnams.store-step'), [
        'step' => 2,
        'items' => [[
            'uid' => 'snapshot-manual',
            'work_category_mode' => 'manual',
            'work_category_manual' => 'Kategori transaksi khusus',
            'work_type_mode' => 'manual',
            'work_type_manual' => 'Jenis transaksi khusus',
            'material_spec_mode' => 'manual',
            'material_spec_manual' => 'Material transaksi khusus',
            'unit_mode' => 'manual',
            'unit_manual' => 'Siklus',
            'volume' => 3,
            'kompleksitas' => 'low',
            'price_source' => 'manual',
            'harga_manual' => '1250.50',
            'alasan_harga' => 'Harga disepakati khusus transaksi.',
            'description' => 'Pekerjaan dengan data transaksi manual',
        ]],
    ])->assertRedirect(route('petugas.opnams.create', ['step' => 3]));

    $this->post(route('petugas.opnams.store-step'), ['step' => 3]);
    $this->post(route('petugas.opnams.store-step'), ['step' => 4]);
    $this->post(route('petugas.opnams.store-step'), ['step' => 5]);

    $item = OpnamItem::firstOrFail();
    expect($item->tariff_id)->toBeNull()
        ->and($item->work_category_name)->toBe('Kategori transaksi khusus')
        ->and($item->work_type_name)->toBe('Jenis transaksi khusus')
        ->and($item->material_spec_name)->toBe('Material transaksi khusus')
        ->and($item->unit_name)->toBe('Siklus')
        ->and($item->price_source)->toBe('manual')
        ->and((float) $item->unit_price)->toBe(1250.5)
        ->and((float) $item->subtotal)->toBe(3751.5)
        ->and((float) Opnam::firstOrFail()->total_biaya)->toBe(3751.5)
        ->and(WorkCategory::count())->toBe($jumlahKategori)
        ->and(WorkType::count())->toBe($jumlahJenis)
        ->and(MaterialSpec::count())->toBe($jumlahMaterial)
        ->and(Unit::count())->toBe($jumlahSatuan);

    $opnam = Opnam::firstOrFail();
    $this->get(route('petugas.opnams.edit', $opnam))
        ->assertOk()
        ->assertSee('Kategori transaksi khusus')
        ->assertSee('Jenis transaksi khusus')
        ->assertSee('Material transaksi khusus')
        ->assertSee('Siklus');

    $this->put(route('petugas.opnams.items.update', [$opnam, $item]), [
        'work_category_mode' => 'manual',
        'work_category_manual' => 'Kategori transaksi khusus',
        'work_type_mode' => 'manual',
        'work_type_manual' => 'Jenis transaksi khusus',
        'material_spec_mode' => 'manual',
        'material_spec_manual' => 'Material transaksi khusus',
        'unit_mode' => 'manual',
        'unit_manual' => 'Siklus',
        'volume' => 4,
        'kompleksitas' => 'low',
        'price_source' => 'manual',
        'harga_manual' => '100.25',
        'alasan_harga' => 'Perubahan harga manual transaksi.',
        'description' => 'Item manual diperbarui',
    ])->assertRedirect();

    expect((float) $item->fresh()->unit_price)->toBe(100.25)
        ->and((float) $item->fresh()->subtotal)->toBe(401.0)
        ->and((float) $opnam->fresh()->total_biaya)->toBe(401.0);
    $this->actingAs($data['petugas'])
        ->get(route('petugas.opnams.show', $opnam))
        ->assertOk()
        ->assertSee('Kategori transaksi khusus')
        ->assertSee('Jenis transaksi khusus')
        ->assertSee('Material transaksi khusus')
        ->assertSee('Siklus');

    $opnam->update(['status' => Opnam::STATUS_DISETUJUI]);
    $billing = Billing::create([
        'opnam_id' => $opnam->id,
        'status' => Billing::STATUS_MENUNGGU_APPROVAL,
        'subtotal_amount' => $opnam->total_biaya,
        'adjustment_amount' => 0,
        'total_amount' => $opnam->total_biaya,
    ]);
    $direksi = User::create([
        'name' => 'Direksi Snapshot', 'username' => 'direksi-snapshot', 'email' => 'direksi-snapshot@example.com',
        'password' => 'password', 'role' => 'direksi', 'is_active' => true,
    ]);

    $this->actingAs($data['admin'])
        ->get(route('admin.review-opnams.show', $opnam))
        ->assertOk()
        ->assertSee('Kategori transaksi khusus')
        ->assertSee('Jenis transaksi khusus')
        ->assertSee('Material transaksi khusus')
        ->assertSee('Siklus');

    $this->actingAs($direksi)
        ->get(route('direksi.tagihans.show', $billing))
        ->assertOk()
        ->assertSee('Kategori transaksi khusus')
        ->assertSee('Material transaksi khusus')
        ->assertSee('Siklus');

    $this->actingAs($direksi)
        ->get(route('repair-history.show', $data['ship']))
        ->assertOk()
        ->assertSee('Jenis transaksi khusus')
        ->assertSee('Material transaksi khusus')
        ->assertSee('Siklus');
});

test('item tanpa price_source dibaca sebagai master dan tetap memakai tarif berlaku', function () {
    $data = siapkanDataHargaManual();
    $this->actingAs($data['petugas']);
    langkahSatuHargaManual($data);

    $this->post(route('petugas.opnams.store-step'), [
        'step' => 2,
        'items' => [[
            'uid' => 'master-1',
            'work_category_id' => $data['category']->id,
            'work_type_id' => $data['type']->id,
            'material_spec_id' => $data['material']->id,
            'unit_id' => $data['unit']->id,
            'volume' => 2,
            'kompleksitas' => 'low',
            'description' => 'Harga master',
        ]],
    ])->assertRedirect(route('petugas.opnams.create', ['step' => 3]));

    $this->post(route('petugas.opnams.store-step'), ['step' => 3]);
    $this->post(route('petugas.opnams.store-step'), ['step' => 4]);
    $this->post(route('petugas.opnams.store-step'), ['step' => 5]);

    $item = OpnamItem::firstOrFail();
    expect($item->price_source)->toBe('master')
        ->and((float) $item->unit_price)->toBe(1000.0);
});

test('edit draft manual mempertahankan harga manual dan memperbarui tariff_id pembanding', function () {
    $data = siapkanDataHargaManual();
    $this->actingAs($data['petugas']);

    $opnam = Opnam::create([
        'opnam_number' => 'OPN-HRG-001', 'ship_id' => $data['ship']->id, 'created_by' => $data['petugas']->id,
        'status' => Opnam::STATUS_DRAFT, 'tanggal_opnam' => '2026-06-25', 'total_biaya' => 3501,
    ]);
    $item = OpnamItem::create([
        'opnam_id' => $opnam->id, 'tariff_id' => $data['tariff']->id, 'volume' => 2,
        'unit_price' => 1750.5, 'price_source' => 'manual', 'subtotal' => 3501, 'faktor' => 1,
        'faktor_ketebalan' => 1, 'faktor_kompleksitas' => 1, 'kompleksitas' => 'low',
        'catatan_tambahan' => 'Harga disepakati pemilik.', 'description' => 'Item manual', 'sort_order' => 1,
    ]);

    $this->get(route('petugas.opnams.edit', $opnam))
        ->assertOk()
        ->assertSee('Sumber: Manual')
        ->assertSee('Harga disepakati pemilik.');

    $this->put(route('petugas.opnams.items.update', [$opnam, $item]), [
        'work_category_id' => $data['category']->id,
        'work_type_id' => $data['type']->id,
        'material_spec_id' => $data['materialDua']->id,
        'unit_id' => $data['unitDua']->id,
        'volume' => 1,
        'kompleksitas' => 'low',
        'price_source' => 'manual',
        'harga_manual' => '1750.50',
        'alasan_harga' => 'Harga disepakati pemilik.',
        'description' => 'Item manual',
    ])->assertRedirect();

    $item = $item->fresh();
    expect($item->price_source)->toBe('manual')
        ->and((float) $item->unit_price)->toBe(1750.5)
        ->and($item->tariff_id)->toBe($data['tariffDua']->id)
        ->and((float) $item->subtotal)->toBe(1750.5)
        ->and((float) $opnam->fresh()->total_biaya)->toBe(1750.5);
});
