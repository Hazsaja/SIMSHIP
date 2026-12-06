<?php

use App\Models\Opnam;
use App\Models\Owner;
use App\Models\Ship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function kirimUser(string $role, string $username): User
{
    return User::create([
        'name' => ucfirst($role).' Kirim',
        'username' => $username,
        'email' => $username.'@example.com',
        'password' => 'password',
        'role' => $role,
        'is_active' => true,
    ]);
}

function kirimOpnam(User $petugas, string $status, string $nomor): Opnam
{
    $owner = Owner::create(['name' => 'PT Kirim Uji']);
    $ship = Ship::create([
        'owner_id' => $owner->id,
        'name' => 'KM Kirim Uji',
        'hull_number' => 'KIR-'.$nomor,
        'jenis_kapal' => 'Kapal Kargo',
    ]);

    return Opnam::create([
        'opnam_number' => $nomor,
        'ship_id' => $ship->id,
        'created_by' => $petugas->id,
        'status' => $status,
        'tanggal_opnam' => '2026-06-25',
        'total_biaya' => 1234.56,
    ]);
}

function kirimDataWizard(): array
{
    $admin = kirimUser('admin', 'admin-kirim');
    $petugas = kirimUser('petugas', 'petugas-kirim');
    $owner = Owner::create(['name' => 'PT Wizard Kirim']);
    $ship = Ship::create([
        'owner_id' => $owner->id,
        'name' => 'KM Wizard Kirim',
        'hull_number' => 'WIZ-KIR-001',
        'jenis_kapal' => 'Kapal Kargo',
    ]);
    $category = \App\Models\WorkCategory::create(['name' => 'Pekerjaan Lambung']);
    $type = \App\Models\WorkType::create([
        'work_category_id' => $category->id,
        'name' => 'Penggantian Pelat Lambung',
    ]);
    $material = \App\Models\MaterialSpec::create([
        'work_type_id' => $type->id,
        'name' => 'Marine Plate AH36',
    ]);
    $unit = \App\Models\Unit::create(['code' => 'm2-kirim', 'name' => 'm²']);
    $tariff = \App\Models\Tariff::create([
        'material_spec_id' => $material->id,
        'unit_id' => $unit->id,
        'created_by' => $admin->id,
        'price' => 1000,
        'effective_from' => '2026-01-01',
    ]);

    return compact('admin', 'petugas', 'ship', 'category', 'type', 'material', 'unit', 'tariff');
}

test('wizard final review mengirim opnam langsung ke menunggu_review', function () {
    $data = kirimDataWizard();
    $this->actingAs($data['petugas']);

    $this->post(route('petugas.opnams.store-step'), [
        'step' => 1,
        'ship_id' => $data['ship']->id,
        'tanggal_opnam' => '2026-06-25',
        'lokasi' => 'Dock 01 — Graving Dock',
    ])->assertRedirect(route('petugas.opnams.create', ['step' => 2]));

    $this->post(route('petugas.opnams.store-step'), [
        'step' => 2,
        'items' => [[
            'uid' => 'item-kirim',
            'work_category_id' => $data['category']->id,
            'work_type_id' => $data['type']->id,
            'material_spec_id' => $data['material']->id,
            'unit_id' => $data['unit']->id,
            'volume' => 2,
            'kompleksitas' => 'low',
            'description' => 'Penggantian pelat',
        ]],
    ])->assertRedirect(route('petugas.opnams.create', ['step' => 3]));

    $this->post(route('petugas.opnams.store-step'), ['step' => 3])
        ->assertRedirect(route('petugas.opnams.create', ['step' => 4]));
    $this->post(route('petugas.opnams.store-step'), ['step' => 4])
        ->assertRedirect(route('petugas.opnams.create', ['step' => 5]));

    $this->post(route('petugas.opnams.store-step'), ['step' => 5, 'aksi' => 'kirim'])
        ->assertRedirect(route('petugas.opnams.index'));

    $opnam = Opnam::firstOrFail();
    expect($opnam->status)->toBe(Opnam::STATUS_MENUNGGU_REVIEW)
        ->and($opnam->submitted_at)->not->toBeNull()
        ->and((float) $opnam->total_biaya)->toBe(2000.0);

    $history = $opnam->statusHistories()->firstOrFail();
    expect($history->from_status)->toBe(Opnam::STATUS_DRAFT)
        ->and($history->to_status)->toBe(Opnam::STATUS_MENUNGGU_REVIEW)
        ->and((int) $history->changed_by)->toBe($data['petugas']->id);

    $this->actingAs($data['admin'])
        ->get(route('admin.review-opnams.index'))
        ->assertOk()
        ->assertSee($opnam->opnam_number);
});

test('draft tersimpan dapat diajukan ke admin oleh pemiliknya', function () {
    $petugas = kirimUser('petugas', 'petugas-draft-kirim');
    $admin = kirimUser('admin', 'admin-draft-kirim');
    $opnam = kirimOpnam($petugas, Opnam::STATUS_DRAFT, 'OPN-DRAFT-001');

    $this->actingAs($petugas)
        ->post(route('petugas.opnams.submit', $opnam))
        ->assertRedirect(route('petugas.opnams.index'));

    $opnam->refresh();
    expect($opnam->status)->toBe(Opnam::STATUS_MENUNGGU_REVIEW)
        ->and($opnam->submitted_at)->not->toBeNull()
        ->and((float) $opnam->total_biaya)->toBe(1234.56)
        ->and($opnam->statusHistories()->count())->toBe(1);

    $this->actingAs($admin)
        ->get(route('admin.review-opnams.index'))
        ->assertOk()
        ->assertSee($opnam->opnam_number);
});

test('petugas lain dan admin tidak dapat mengajukan draft', function () {
    $pemilik = kirimUser('petugas', 'pemilik-kirim');
    $lain = kirimUser('petugas', 'petugas-lain-kirim');
    $admin = kirimUser('admin', 'admin-lain-kirim');
    $opnam = kirimOpnam($pemilik, Opnam::STATUS_DRAFT, 'OPN-TOLAK-001');

    $this->actingAs($lain)
        ->post(route('petugas.opnams.submit', $opnam))
        ->assertForbidden();

    $this->actingAs($admin)
        ->post(route('petugas.opnams.submit', $opnam))
        ->assertForbidden();

    $opnam->refresh();
    expect($opnam->status)->toBe(Opnam::STATUS_DRAFT)
        ->and($opnam->submitted_at)->toBeNull()
        ->and($opnam->statusHistories()->count())->toBe(0);
});

test('opnam yang sudah diajukan tidak dapat dikirim dua kali', function () {
    $petugas = kirimUser('petugas', 'petugas-dobel-kirim');
    $opnam = kirimOpnam($petugas, Opnam::STATUS_DRAFT, 'OPN-DOBEL-001');

    $this->actingAs($petugas)->post(route('petugas.opnams.submit', $opnam));
    $submittedAt = $opnam->fresh()->submitted_at;

    $this->actingAs($petugas)
        ->post(route('petugas.opnams.submit', $opnam))
        ->assertForbidden();

    $opnam->refresh();
    expect($opnam->statusHistories()->count())->toBe(1)
        ->and($opnam->submitted_at->toDateTimeString())->toBe($submittedAt->toDateTimeString());
});

test('tombol kirim tersedia di final review dan di halaman draft', function () {
    $petugas = kirimUser('petugas', 'petugas-tombol-kirim');
    $opnam = kirimOpnam($petugas, Opnam::STATUS_DRAFT, 'OPN-TOMBOL-001');

    $this->actingAs($petugas)
        ->get(route('petugas.opnams.create', ['step' => 5]))
        ->assertOk()
        ->assertSee('name="aksi"', false)
        ->assertSee('value="kirim"', false)
        ->assertDontSee('Menunggu penetapan pemilik PT-07');

    $this->actingAs($petugas)
        ->get(route('petugas.opnams.edit', $opnam))
        ->assertOk()
        ->assertSee(route('petugas.opnams.submit', $opnam), false)
        ->assertSee('Kirim untuk Review');
});

test('opname saya menautkan detail untuk opnam yang sudah dikirim', function () {
    $petugas = kirimUser('petugas', 'petugas-detail-kirim');
    $opnam = kirimOpnam($petugas, Opnam::STATUS_MENUNGGU_REVIEW, 'OPN-DETAIL-001');

    $this->actingAs($petugas)
        ->get(route('petugas.opnams.index'))
        ->assertOk()
        ->assertSee(route('petugas.opnams.show', $opnam), false)
        ->assertDontSee('Detail belum tersedia');
});
