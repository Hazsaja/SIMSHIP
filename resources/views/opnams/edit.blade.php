@extends('layouts.simship')

@section('title', 'Edit Draft Opnam')
@section('crumb', 'Edit Draft Opnam')

@section('content')
    @php
        $rupiah = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    @endphp

    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
        <div>
            <h1>{{ $opnam->opnam_number }}</h1>
            <p class="subtitle">{{ $opnam->ship?->name }} &nbsp;•&nbsp; Jenis Kapal: {{ $opnam->jenis_kapal ?: '-' }} &nbsp;•&nbsp; {{ $opnam->tanggal_opnam?->format('d M Y') }} &nbsp;•&nbsp; Estimasi {{ $rupiah($opnam->total_biaya) }}</p>
        </div>
        <div style="display:flex; gap:8px; align-items:center;">
            <a href="{{ route('petugas.opnams.index') }}" class="btn btn-light">← Kembali</a>
            <form method="POST" action="{{ route('petugas.opnams.submit', $opnam) }}"
                  onsubmit="return confirm('Kirim opnam ini untuk ditinjau Admin? Setelah dikirim, item tidak lagi dapat diubah.')">
                @csrf
                <button type="submit" class="btn btn-primary">Kirim untuk Review</button>
            </form>
        </div>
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
        <h3 style="margin:0 0 4px;">Detail Pekerjaan</h3>
        <p style="color:#64748b; font-size:12px; margin:0 0 16px;">Ubah atau hapus item hanya pada opnam berstatus draft. Harga default berasal dari tarif master; mode manual memakai harga yang diinput Petugas untuk transaksi ini saja dan wajib disertai alasan. Perubahan tarif master tidak memengaruhi item tersimpan.</p>

        @forelse ($opnam->items as $item)
            @php
                $materialSekarang = $item->tariff?->materialSpec;
                $jenisSekarang = $materialSekarang?->workType;
                $kategoriSekarang = $jenisSekarang?->workCategory;
                $kompleksitasSekarang = old('kompleksitas', $item->kompleksitas ?? 'low');
                $pilihanMaster = $item->tariff_id !== null;
                $namaKategori = $item->work_category_name ?? $kategoriSekarang?->name ?? '';
                $namaJenis = $item->work_type_name ?? $jenisSekarang?->name ?? '';
                $namaMaterial = $item->material_spec_name ?? $materialSekarang?->name ?? '';
                $namaSatuan = $item->unit_name ?? $item->tariff?->unit?->name ?? '';
            @endphp
            <div class="card" style="background:#f8fafc; margin-bottom:14px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                    <strong>Item Pekerjaan {{ $loop->iteration }}</strong>
                    <span style="font-size:12px; color:#475569;">Subtotal tersimpan: <strong>{{ $rupiah($item->subtotal) }}</strong></span>
                </div>

                <form method="POST" action="{{ route('petugas.opnams.items.update', [$opnam, $item]) }}">
                    @csrf
                    @method('PUT')
                    <div class="grid">
                        <div>
                            <label>Kategori Pekerjaan *</label>
                            <select name="work_category_mode" class="data-mode" data-key="work_category">
                                <option value="master" @selected(old('work_category_mode', $pilihanMaster ? 'master' : 'manual') === 'master')>Pilih dari master</option>
                                <option value="manual" @selected(old('work_category_mode', $pilihanMaster ? 'master' : 'manual') === 'manual')>Input manual</option>
                            </select>
                            <select name="work_category_id" class="master-value" required>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((string) old('work_category_id', $kategoriSekarang?->id) === (string) $category->id)>{{ $category->name }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="work_category_manual" class="manual-value" maxlength="255" value="{{ old('work_category_manual', $pilihanMaster ? '' : $namaKategori) }}" placeholder="Ketik kategori...">
                        </div>
                        <div>
                            <label>Jenis Pekerjaan *</label>
                            <select name="work_type_mode" class="data-mode" data-key="work_type">
                                <option value="master" @selected(old('work_type_mode', $pilihanMaster ? 'master' : 'manual') === 'master')>Pilih dari master</option>
                                <option value="manual" @selected(old('work_type_mode', $pilihanMaster ? 'master' : 'manual') === 'manual')>Input manual</option>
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
                            <input type="text" name="work_type_manual" class="manual-value" maxlength="255" value="{{ old('work_type_manual', $pilihanMaster ? '' : $namaJenis) }}" placeholder="Ketik jenis pekerjaan...">
                        </div>
                        <div>
                            <label>Material *</label>
                            <select name="material_spec_mode" class="data-mode" data-key="material_spec">
                                <option value="master" @selected(old('material_spec_mode', $pilihanMaster ? 'master' : 'manual') === 'master')>Pilih dari master</option>
                                <option value="manual" @selected(old('material_spec_mode', $pilihanMaster ? 'master' : 'manual') === 'manual')>Input manual</option>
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
                            <input type="text" name="material_spec_manual" class="manual-value" maxlength="255" value="{{ old('material_spec_manual', $pilihanMaster ? '' : $namaMaterial) }}" placeholder="Ketik material...">
                        </div>
                        <div>
                            <label>Satuan *</label>
                            <select name="unit_mode" class="data-mode" data-key="unit">
                                <option value="master" @selected(old('unit_mode', $pilihanMaster ? 'master' : 'manual') === 'master')>Pilih dari master</option>
                                <option value="manual" @selected(old('unit_mode', $pilihanMaster ? 'master' : 'manual') === 'manual')>Input manual</option>
                            </select>
                            <select name="unit_id" class="master-value" required>
                                @foreach ($units as $unit)
                                    <option value="{{ $unit->id }}" @selected((string) old('unit_id', $item->tariff?->unit_id) === (string) $unit->id)>{{ $unit->name }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="unit_manual" class="manual-value" maxlength="255" value="{{ old('unit_manual', $pilihanMaster ? '' : $namaSatuan) }}" placeholder="Ketik satuan...">
                        </div>
                        <div><label>Kuantitas *</label><input type="number" name="volume" step="0.01" min="0" required value="{{ old('volume', $item->volume) }}"></div>
                        <div><label>Ketebalan Pelat (mm)</label><input type="number" name="ketebalan" min="0" value="{{ old('ketebalan', $item->ketebalan) }}"></div>
                        <div>
                            <label>Kompleksitas *</label>
                            <select name="kompleksitas" required>
                                @foreach (['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'] as $nilai => $label)
                                    <option value="{{ $nilai }}" @selected($kompleksitasSekarang === $nilai)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label>Sumber Harga *</label>
                            <div style="display:flex; border:1px solid #cbd5e1; border-radius:6px; overflow:hidden;">
                                @foreach (['master' => 'Tarif Master', 'manual' => 'Input Manual'] as $nilai => $labelSumber)
                                    <label class="harga-mode-label" style="flex:1; text-align:center; padding:8px 0; cursor:pointer; font-size:12px; font-weight:600;">
                                        <input type="radio" name="price_source" value="{{ $nilai }}" class="harga-mode" @checked(old('price_source', $item->price_source ?? 'master') === $nilai) style="display:none;">
                                        {{ $labelSumber }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <div class="harga-manual-wrap" style="margin-top:12px;">
                        <div><label>Harga Satuan Manual *</label>
                            <input type="number" name="harga_manual" class="harga-manual" step="0.01" min="0" value="{{ old('harga_manual', ($item->price_source ?? 'master') === 'manual' ? $item->unit_price : '') }}">
                        </div>
                        <div style="margin-top:8px;"><label>Alasan Harga Manual *</label>
                            <textarea name="alasan_harga" class="alasan-harga" rows="2" placeholder="Wajib diisi, meski nominal sama dengan tarif master...">{{ old('alasan_harga', ($item->price_source ?? 'master') === 'manual' ? $item->catatan_tambahan : '') }}</textarea>
                        </div>
                    </div>
                    <div style="margin-top:12px;"><label>Deskripsi Pekerjaan *</label><textarea name="description" rows="2" required>{{ old('description', $item->description) }}</textarea></div>
                    <div class="catatan-tambahan-wrap" style="margin-top:12px;"><label>Catatan Tambahan</label><textarea name="catatan_tambahan" rows="2">{{ old('catatan_tambahan', $item->catatan_tambahan) }}</textarea></div>
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:12px;">
                        <small style="color:#64748b;">Harga satuan tersimpan: {{ $rupiah($item->unit_price) }} &nbsp;•&nbsp; Sumber: {{ ($item->price_source ?? 'master') === 'manual' ? 'Manual' : 'Master' }} &nbsp;•&nbsp; Faktor: {{ $item->faktor }}x</small>
                        <button type="submit" class="btn btn-primary">Simpan Item</button>
                    </div>
                </form>

                <form method="POST" action="{{ route('petugas.opnams.items.destroy', [$opnam, $item]) }}" onsubmit="return confirm('Hapus item ini dan lampirannya?');" style="margin-top:8px;">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-light" style="padding:5px 10px; color:#991b1b;">Hapus Item</button>
                </form>
            </div>
        @empty
            <p style="color:#94a3b8;">Belum ada item pekerjaan.</p>
        @endforelse
    </div>

    <div class="card">
        <h3 style="margin:0 0 4px;">Tambah Item Pekerjaan</h3>
        <p style="color:#64748b; font-size:12px; margin:0 0 16px;">Tarif dicari otomatis dari material dan satuan yang berlaku pada tanggal opnam.</p>
        <form method="POST" action="{{ route('petugas.opnams.items.store', $opnam) }}">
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
            </div>
            <div style="margin-top:12px;">
                <label>Sumber Harga *</label>
                <div class="manual-data-note info" style="display:none;">Data pekerjaan manual tidak memakai tarif master. Masukkan harga satuan dan alasan; data hanya disimpan sebagai snapshot transaksi.</div>
                <div style="display:flex; border:1px solid #cbd5e1; border-radius:6px; overflow:hidden;">
                    @foreach (['master' => 'Tarif Master', 'manual' => 'Input Manual'] as $nilai => $labelSumber)
                        <label class="harga-mode-label" style="flex:1; text-align:center; padding:8px 0; cursor:pointer; font-size:12px; font-weight:600;">
                            <input type="radio" name="price_source" value="{{ $nilai }}" class="harga-mode" @checked(old('price_source', 'master') === $nilai) style="display:none;">
                            {{ $labelSumber }}
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="harga-manual-wrap" style="margin-top:12px;">
                <div><label>Harga Satuan Manual *</label>
                    <input type="number" name="harga_manual" class="harga-manual" step="0.01" min="0" value="{{ old('harga_manual') }}">
                </div>
                <div style="margin-top:8px;"><label>Alasan Harga Manual *</label>
                    <textarea name="alasan_harga" class="alasan-harga" rows="2" placeholder="Wajib diisi, meski nominal sama dengan tarif master...">{{ old('alasan_harga') }}</textarea>
                </div>
            </div>
            <div style="margin-top:12px;"><label>Deskripsi Pekerjaan *</label><textarea name="description" rows="2" required placeholder="Jelaskan lokasi dan lingkup pekerjaan...">{{ old('description') }}</textarea></div>
            <div class="catatan-tambahan-wrap" style="margin-top:12px;"><label>Catatan Tambahan</label><textarea name="catatan_tambahan" rows="2">{{ old('catatan_tambahan') }}</textarea></div>
            <div style="margin-top:12px;"><button type="submit" class="btn btn-primary">+ Tambah Item</button></div>
        </form>
    </div>
@endsection

@push('scripts')
    @php
        $unitJson = $units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values();
        $tariffJson = $tariffs->map(fn ($t) => [
            'material' => $t->material_spec_id,
            'unit' => $t->unit_id,
            'effective_from' => (string) $t->effective_from,
        ])->values();
    @endphp
    <script>
        const units = @json($unitJson);
        const tariffs = @json($tariffJson);
        const tanggalOpnam = @json($tanggalOpnam ? $tanggalOpnam->toDateString() : now()->toDateString());
        const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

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
            const aturData = () => {
                const modes = [...form.querySelectorAll('.data-mode')];
                if (!modes.length) return;
                if (form.querySelector('[data-key="work_category"]')?.value === 'manual') {
                    const typeMode = form.querySelector('[data-key="work_type"]');
                    if (typeMode) typeMode.value = 'manual';
                }
                if (form.querySelector('[data-key="work_type"]')?.value === 'manual') {
                    const materialMode = form.querySelector('[data-key="material_spec"]');
                    if (materialMode) materialMode.value = 'manual';
                }

                modes.forEach((mode) => {
                    const key = mode.dataset.key;
                    const master = form.querySelector(`[name="${key}_id"]`);
                    const manualInput = form.querySelector(`[name="${key}_manual"]`);
                    if (!master || !manualInput) return;

                    const manual = mode.value === 'manual';
                    if (manual && !manualInput.value.trim() && master.value) {
                        manualInput.value = master.selectedOptions[0]?.textContent.trim() || '';
                    }
                    master.disabled = manual;
                    master.required = !manual;
                    master.style.display = manual ? 'none' : '';
                    manualInput.disabled = !manual;
                    manualInput.required = manual;
                    manualInput.style.display = manual ? '' : 'none';
                });

                const hasManualData = modes.some((mode) => mode.value === 'manual');
                const manualPrice = form.querySelector('.harga-mode[value="manual"]');
                const masterPrice = form.querySelector('.harga-mode[value="master"]');
                if (hasManualData && manualPrice) {
                    manualPrice.checked = true;
                    if (masterPrice) masterPrice.disabled = true;
                } else if (masterPrice) {
                    masterPrice.disabled = false;
                }

                aturHarga();
                const materialMode = form.querySelector('[data-key="material_spec"]')?.value;
                const unit = form.querySelector('select[name="unit_id"]');
                if (unit && materialMode === 'master' && !hasManualData) {
                    const material = form.querySelector('select[name="material_spec_id"]');
                    const selectedUnit = unit.value;
                    unit.innerHTML = unitOptions(material?.value, selectedUnit);
                }
            };

            const aturHarga = () => {
                const manual = form.querySelector('input[name="price_source"]:checked')?.value === 'manual';
                const panel = form.querySelector('.harga-manual-wrap');
                const catatan = form.querySelector('.catatan-tambahan-wrap');
                if (panel) panel.style.display = manual ? '' : 'none';
                if (catatan) catatan.style.display = manual ? 'none' : '';
                const harga = form.querySelector('.harga-manual');
                const alasan = form.querySelector('.alasan-harga');
                if (harga) harga.required = manual;
                if (alasan) alasan.required = manual;
                form.querySelectorAll('.harga-mode-label').forEach((label) => {
                    const aktif = label.querySelector('input').checked;
                    label.style.background = aktif ? '#dbeafe' : '#fff';
                    label.style.color = aktif ? '#1d4ed8' : '#475569';
                });
            };
            form.querySelectorAll('input[name="price_source"]').forEach((radio) => {
                radio.addEventListener('change', aturData);
            });
            form.querySelectorAll('.data-mode').forEach((mode) => {
                mode.addEventListener('change', aturData);
            });
            aturData();

            const material = form.querySelector('select[name="material_spec_id"]');
            const unit = form.querySelector('select[name="unit_id"]');
            material?.addEventListener('change', aturData);
            if (!material || !unit) return;
        });
    </script>
@endpush
