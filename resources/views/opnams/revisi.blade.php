@extends('layouts.simship')

@section('title', 'Revisi Data Opnam')
@section('crumb', 'Revisi Data Opnam')

@section('content')
    @php
        $rupiah = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    @endphp

    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:16px; flex-wrap:wrap;">
        <div>
            <h1>Revisi {{ $opnam->opnam_number }}</h1>
            <p class="subtitle">Revisi oleh {{ $mode }} &nbsp;•&nbsp; {{ $opnam->ship?->name ?? '-' }} &nbsp;•&nbsp; Estimasi {{ $rupiah($opnam->total_biaya) }}</p>
        </div>
        <a href="{{ $urls['kembali'] }}" class="btn btn-light">Kembali</a>
    </div>

    @if (session('status'))
        <div class="card" style="border-color:#bbf7d0; background:#f0fdf4; color:#166534;">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="card" style="border-color:#fecaca; background:#fef2f2; color:#991b1b;">
            @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
        </div>
    @endif

    <div class="card">
        <h3 style="margin:0 0 12px;">Informasi Opnam</h3>
        <form method="POST" action="{{ $urls['simpan_opnam'] }}" class="stack">
            @csrf
            @method('PUT')
            <div class="two-col">
                <div>
                    <label for="tanggal_opnam">Tanggal Opname *</label>
                    <input id="tanggal_opnam" type="date" name="tanggal_opnam" value="{{ old('tanggal_opnam', $opnam->tanggal_opnam?->toDateString()) }}" required>
                    @error('tanggal_opnam') <div class="error">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label>Jenis Kapal</label>
                    <div>{{ $opnam->jenis_kapal ?: '-' }}</div>
                </div>
            </div>
            <div>
                <label for="catatan">Catatan Opnam</label>
                <textarea id="catatan" name="catatan" rows="3">{{ old('catatan', $opnam->catatan) }}</textarea>
                @error('catatan') <div class="error">{{ $message }}</div> @enderror
            </div>
            <div><button type="submit" class="btn btn-primary">Simpan Data Opnam</button></div>
        </form>
    </div>

    <div class="card">
        <h3 style="margin:0 0 4px;">Detail Pekerjaan</h3>
        <p class="muted" style="margin:0 0 16px;">Harga satuan hanya dicari ulang bila material atau satuan diubah. Subtotal dan total dihitung ulang memakai kalkulator yang sama dengan form pencatatan.</p>

        @forelse ($opnam->items as $item)
            @php
                $materialSekarang = $item->tariff?->materialSpec;
                $jenisSekarang = $materialSekarang?->workType;
                $kategoriSekarang = $jenisSekarang?->workCategory;
                $itemPunyaMaster = $item->tariff_id !== null;
            @endphp
            <div class="card" style="background:#f8fafc; margin-bottom:14px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                    <strong>Item Pekerjaan {{ $loop->iteration }}</strong>
                    <span class="muted" style="font-size:12px;">Subtotal tersimpan: <strong>{{ $rupiah($item->subtotal) }}</strong></span>
                </div>

                <form method="POST" action="{{ $urls['item_update']($item) }}">
                    @csrf
                    @method('PUT')
                    <div class="grid">
                        <div>
                            <label>Kategori Pekerjaan *</label>
                            <select name="work_category_mode" class="data-mode" data-key="work_category">
                                <option value="master" @selected($itemPunyaMaster)>Pilih dari master</option>
                                <option value="manual" @selected(! $itemPunyaMaster)>Input manual</option>
                            </select>
                            <select name="work_category_id" class="master-value" required>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((string) old('work_category_id', $kategoriSekarang?->id) === (string) $category->id)>{{ $category->name }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="work_category_manual" class="manual-value" maxlength="255" value="{{ $item->work_category_name ?? $kategoriSekarang?->name }}" placeholder="Ketik kategori...">
                        </div>
                        <div>
                            <label>Jenis Pekerjaan *</label>
                            <select name="work_type_mode" class="data-mode" data-key="work_type">
                                <option value="master" @selected($itemPunyaMaster)>Pilih dari master</option>
                                <option value="manual" @selected(! $itemPunyaMaster)>Input manual</option>
                            </select>
                            <select name="work_type_id" class="master-value" required>
                                @foreach ($categories as $category)
                                    <optgroup label="{{ $category->name }}">
                                        @foreach ($workTypes->where('work_category_id', $category->id) as $workType)
                                            <option value="{{ $workType->id }}" @selected((string) old('work_type_id', $jenisSekarang?->id) === (string) $workType->id)>{{ $workType->name }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <input type="text" name="work_type_manual" class="manual-value" maxlength="255" value="{{ $item->work_type_name ?? $jenisSekarang?->name }}" placeholder="Ketik jenis pekerjaan...">
                        </div>
                        <div>
                            <label>Material *</label>
                            <select name="material_spec_mode" class="data-mode" data-key="material_spec">
                                <option value="master" @selected($itemPunyaMaster)>Pilih dari master</option>
                                <option value="manual" @selected(! $itemPunyaMaster)>Input manual</option>
                            </select>
                            <select name="material_spec_id" class="master-value" required>
                                @foreach ($workTypes as $workType)
                                    <optgroup label="{{ $workType->name }}">
                                        @foreach ($materialSpecs->where('work_type_id', $workType->id) as $material)
                                            <option value="{{ $material->id }}" @selected((string) old('material_spec_id', $materialSekarang?->id) === (string) $material->id)>{{ $material->name }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <input type="text" name="material_spec_manual" class="manual-value" maxlength="255" value="{{ $item->material_spec_name ?? $materialSekarang?->name }}" placeholder="Ketik material...">
                        </div>
                        <div>
                            <label>Satuan *</label>
                            <select name="unit_mode" class="data-mode" data-key="unit">
                                <option value="master" @selected($itemPunyaMaster)>Pilih dari master</option>
                                <option value="manual" @selected(! $itemPunyaMaster)>Input manual</option>
                            </select>
                            <select name="unit_id" class="master-value" required>
                                @foreach ($units as $unit)
                                    <option value="{{ $unit->id }}" @selected((string) old('unit_id', $item->tariff?->unit_id) === (string) $unit->id)>{{ $unit->name }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="unit_manual" class="manual-value" maxlength="255" value="{{ $item->unit_name ?? $item->tariff?->unit?->name }}" placeholder="Ketik satuan...">
                        </div>
                        <div><label>Kuantitas *</label><input type="number" name="volume" step="0.01" min="0" required value="{{ old('volume', $item->volume) }}"></div>
                        <div><label>Ketebalan Pelat (mm)</label><input type="number" name="ketebalan" min="0" value="{{ old('ketebalan', $item->ketebalan) }}"></div>
                        <div>
                            <label>Kompleksitas *</label>
                            <select name="kompleksitas" required>
                                @foreach (['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'] as $nilai => $label)
                                    <option value="{{ $nilai }}" @selected(old('kompleksitas', $item->kompleksitas ?? 'low') === $nilai)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label>Sumber Harga *</label>
                            <select name="price_source" class="price-source">
                                <option value="master" @selected(($item->price_source ?? 'master') === 'master')>Tarif Master</option>
                                <option value="manual" @selected(($item->price_source ?? 'master') === 'manual')>Input Manual</option>
                            </select>
                        </div>
                    </div>
                    <div class="manual-price-fields" style="margin-top:12px;">
                        <div><label>Harga Satuan Manual *</label><input type="number" name="harga_manual" step="0.01" min="0" value="{{ ($item->price_source ?? 'master') === 'manual' ? $item->unit_price : '' }}"></div>
                        <div style="margin-top:8px;"><label>Alasan Harga Manual *</label><textarea name="alasan_harga" rows="2">{{ ($item->price_source ?? 'master') === 'manual' ? $item->catatan_tambahan : '' }}</textarea></div>
                    </div>
                    <div style="margin-top:12px;"><label>Deskripsi Pekerjaan *</label><textarea name="description" rows="2" required>{{ old('description', $item->description) }}</textarea></div>
                    <div style="margin-top:12px;"><label>Catatan Tambahan</label><textarea name="catatan_tambahan" rows="2">{{ old('catatan_tambahan', $item->catatan_tambahan) }}</textarea></div>
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:12px;">
                        <small class="muted">Harga satuan tersimpan: {{ $rupiah($item->unit_price) }} &nbsp;•&nbsp; Faktor: {{ $item->faktor }}x</small>
                        <button type="submit" class="btn btn-primary">Simpan Item</button>
                    </div>
                </form>

                <form method="POST" action="{{ $urls['item_destroy']($item) }}" onsubmit="return confirm('Hapus item ini dan lampirannya?');" style="margin-top:8px;">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-light" style="padding:5px 10px; color:#991b1b;">Hapus Item</button>
                </form>
            </div>
        @empty
            <p class="muted">Belum ada item pekerjaan.</p>
        @endforelse
    </div>

    <div class="card">
        <h3 style="margin:0 0 4px;">Tambah Item Pekerjaan</h3>
        <p class="muted" style="margin:0 0 16px;">Tarif dicari otomatis dari material dan satuan yang berlaku pada tanggal opnam.</p>
        <form method="POST" action="{{ $urls['tambah_item'] }}">
            @csrf
            <div class="grid">
                <div>
                    <label>Kategori Pekerjaan *</label>
                    <select name="work_category_mode" class="data-mode" data-key="work_category">
                        <option value="master" @selected(old('work_category_mode', 'master') === 'master')>Pilih dari master</option>
                        <option value="manual" @selected(old('work_category_mode') === 'manual')>Input manual</option>
                    </select>
                    <select name="work_category_id" class="master-value" required>
                        <option value="">-- Pilih --</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(old('work_category_id') === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="work_category_manual" class="manual-value" maxlength="255" value="{{ old('work_category_manual') }}" placeholder="Ketik kategori...">
                </div>
                <div>
                    <label>Jenis Pekerjaan *</label>
                    <select name="work_type_mode" class="data-mode" data-key="work_type">
                        <option value="master" @selected(old('work_type_mode', 'master') === 'master')>Pilih dari master</option>
                        <option value="manual" @selected(old('work_type_mode') === 'manual')>Input manual</option>
                    </select>
                    <select name="work_type_id" class="master-value" required>
                        <option value="">-- Pilih --</option>
                        @foreach ($workTypes as $workType)
                            <option value="{{ $workType->id }}" @selected(old('work_type_id') === (string) $workType->id)>{{ $workType->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="work_type_manual" class="manual-value" maxlength="255" value="{{ old('work_type_manual') }}" placeholder="Ketik jenis pekerjaan...">
                </div>
                <div>
                    <label>Material *</label>
                    <select name="material_spec_mode" class="data-mode" data-key="material_spec">
                        <option value="master" @selected(old('material_spec_mode', 'master') === 'master')>Pilih dari master</option>
                        <option value="manual" @selected(old('material_spec_mode') === 'manual')>Input manual</option>
                    </select>
                    <select name="material_spec_id" class="master-value" required>
                        <option value="">-- Pilih --</option>
                        @foreach ($materialSpecs as $material)
                            <option value="{{ $material->id }}" @selected(old('material_spec_id') === (string) $material->id)>{{ $material->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="material_spec_manual" class="manual-value" maxlength="255" value="{{ old('material_spec_manual') }}" placeholder="Ketik material...">
                </div>
                <div>
                    <label>Satuan *</label>
                    <select name="unit_mode" class="data-mode" data-key="unit">
                        <option value="master" @selected(old('unit_mode', 'master') === 'master')>Pilih dari master</option>
                        <option value="manual" @selected(old('unit_mode') === 'manual')>Input manual</option>
                    </select>
                    <select name="unit_id" class="master-value" required>
                        <option value="">-- Pilih --</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}" @selected(old('unit_id') === (string) $unit->id)>{{ $unit->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="unit_manual" class="manual-value" maxlength="255" value="{{ old('unit_manual') }}" placeholder="Ketik satuan...">
                </div>
                <div><label>Kuantitas *</label><input type="number" name="volume" step="0.01" min="0" required value="{{ old('volume') }}"></div>
                <div><label>Ketebalan Pelat (mm)</label><input type="number" name="ketebalan" min="0" value="{{ old('ketebalan') }}"></div>
                <div>
                    <label>Kompleksitas *</label>
                    <select name="kompleksitas" required>
                        @foreach (['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'] as $nilai => $label)
                            <option value="{{ $nilai }}" @selected(old('kompleksitas', 'low') === $nilai)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Sumber Harga *</label>
                    <select name="price_source" class="price-source">
                        <option value="master" @selected(old('price_source', 'master') === 'master')>Tarif Master</option>
                        <option value="manual" @selected(old('price_source') === 'manual')>Input Manual</option>
                    </select>
                </div>
            </div>
            <div class="manual-price-fields" style="margin-top:12px;">
                <div><label>Harga Satuan Manual *</label><input type="number" name="harga_manual" step="0.01" min="0" value="{{ old('harga_manual') }}"></div>
                <div style="margin-top:8px;"><label>Alasan Harga Manual *</label><textarea name="alasan_harga" rows="2">{{ old('alasan_harga') }}</textarea></div>
            </div>
            <div style="margin-top:12px;"><label>Deskripsi Pekerjaan *</label><textarea name="description" rows="2" required>{{ old('description') }}</textarea></div>
            <div style="margin-top:12px;"><label>Catatan Tambahan</label><textarea name="catatan_tambahan" rows="2">{{ old('catatan_tambahan') }}</textarea></div>
            <div style="margin-top:12px;"><button type="submit" class="btn btn-primary">+ Tambah Item</button></div>
        </form>
    </div>
@endsection

@push('scripts')
    @php
        $categoryJson = $categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values();
        $typeJson = $workTypes->map(fn ($t) => ['id' => $t->id, 'category' => $t->work_category_id, 'name' => $t->name])->values();
        $materialJson = $materialSpecs->map(fn ($m) => ['id' => $m->id, 'type' => $m->work_type_id, 'name' => $m->name])->values();
        $unitJson = $units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values();
        $tariffJson = $tariffs->map(fn ($t) => [
            'material' => $t->material_spec_id,
            'unit' => $t->unit_id,
            'effective_from' => (string) $t->effective_from,
        ])->values();
    @endphp
    <script>
        const categories = @json($categoryJson);
        const types = @json($typeJson);
        const materials = @json($materialJson);
        const units = @json($unitJson);
        const tariffs = @json($tariffJson);
        const tanggalOpnam = @json($tanggalOpnam ? $tanggalOpnam->toDateString() : now()->toDateString());
        const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

        const options = (list, selected, valueKey, labelKey, filter) => list
            .filter(filter || (() => true))
            .map((o) => `<option value="${o[valueKey]}" ${String(o[valueKey]) === String(selected) ? 'selected' : ''}>${esc(o[labelKey])}</option>`)
            .join('');

        const typeOptions = (category, selected) => '<option value="">-- Pilih --</option>' + options(types, selected, 'id', 'name', (t) => String(t.category) === String(category));
        const materialOptions = (type, selected) => '<option value="">-- Pilih --</option>' + options(materials, selected, 'id', 'name', (m) => String(m.type) === String(type));

        // Satuan mengikuti material yang dipilih dan tarif yang berlaku pada
        // tanggal opnam, sama seperti form pencatatan opnam.
        const unitOptions = (material, selected) => {
            const tarifMaterial = material
                ? tariffs
                    .filter((t) => String(t.effective_from).slice(0, 10) <= tanggalOpnam
                        && String(t.material) === String(material))
                    .map((t) => ({ id: t.unit, name: units.find((u) => String(u.id) === String(t.unit))?.name || '' }))
                    .filter((u, i, arr) => arr.findIndex((x) => x.name === u.name) === i)
                : units;
            const daftar = material && tarifMaterial.length ? tarifMaterial : units;
            return '<option value="">-- Pilih --</option>' + daftar
                .map((o) => `<option value="${o.id}" ${String(o.id) === String(selected) ? 'selected' : ''}>${esc(o.name)}</option>`)
                .join('');
        };

        document.querySelectorAll('form').forEach((form) => {
            const syncData = () => {
                const modes = [...form.querySelectorAll('.data-mode')];
                if (form.querySelector('[data-key="work_category"]')?.value === 'manual') {
                    const typeMode = form.querySelector('[data-key="work_type"]');
                    if (typeMode) typeMode.value = 'manual';
                }
                if (form.querySelector('[data-key="work_type"]')?.value === 'manual') {
                    const materialMode = form.querySelector('[data-key="material_spec"]');
                    if (materialMode) materialMode.value = 'manual';
                }
                if (modes.length) {
                    modes.forEach((mode) => {
                        const key = mode.dataset.key;
                        const master = form.querySelector(`[name="${key}_id"]`);
                        const manual = form.querySelector(`[name="${key}_manual"]`);
                        if (!master || !manual) return;
                        const isManual = mode.value === 'manual';
                        if (isManual && !manual.value.trim() && master.value) manual.value = master.selectedOptions[0]?.textContent.trim() || '';
                        master.disabled = isManual;
                        master.required = !isManual;
                        master.style.display = isManual ? 'none' : '';
                        manual.disabled = !isManual;
                        manual.required = isManual;
                        manual.style.display = isManual ? '' : 'none';
                    });
                }
                const hasManualData = modes.some((mode) => mode.value === 'manual');
                const price = form.querySelector('.price-source');
                if (hasManualData && price) price.value = 'manual';
                const manualPrice = form.querySelector('.manual-price-fields');
                if (manualPrice) manualPrice.style.display = price?.value === 'manual' ? '' : 'none';
                const amount = form.querySelector('[name="harga_manual"]');
                const reason = form.querySelector('[name="alasan_harga"]');
                if (amount) amount.required = price?.value === 'manual';
                if (reason) reason.required = price?.value === 'manual';
            };
            form.querySelectorAll('.data-mode, .price-source').forEach((input) => input.addEventListener('change', syncData));
            syncData();
            const material = form.querySelector('select[name="material_spec_id"]');
            const unit = form.querySelector('select[name="unit_id"]');
            if (!material || !unit) return;
            if (!form.querySelectorAll('.data-mode').length || ![...form.querySelectorAll('.data-mode')].some((mode) => mode.value === 'manual')) {
                unit.innerHTML = unitOptions(material.value, unit.value);
            }
            material.addEventListener('change', () => {
                unit.innerHTML = unitOptions(material.value, null);
            });
        });
    </script>
@endpush
