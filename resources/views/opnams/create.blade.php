@extends('layouts.simship')

@section('title', 'Buat Opname')
@section('crumb', 'Buat Opname')

@section('content')
    @php
        $steps = [1 => 'Informasi Kapal', 2 => 'Detail Pekerjaan', 3 => 'Estimasi Biaya', 4 => 'Bukti Pekerjaan', 5 => 'Final Review'];
        $shipDraft = $shipDraft ?? null;
        $rupiah = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
        $formatAngka = function ($n, int $desimal = 2) {
            $teks = number_format((float) $n, $desimal, ',', '.');

            return rtrim(rtrim($teks, '0'), ',');
        };
        $formatFaktor = fn ($n) => $formatAngka($n ?? 1).'x';
        $subtotalDraft = collect($draft['items'] ?? [])->sum('subtotal');

        // Setelah validasi gagal, old input adalah sumber kebenaran. Tanpa old
        // input, pakai draft sesi supaya pilihan kapal tetap tampil saat
        // Petugas kembali ke langkah 1. Old input dari langkah lain diabaikan
        // untuk data kapal.
        $oldKapal = session()->hasOldInput('ship_mode')
            || session()->hasOldInput('ship_id')
            || session()->hasOldInput('new_ship');
        $shipIdTerpilih = $oldKapal
            ? (string) old('ship_id', '')
            : (string) ($draft['ship_id'] ?? '');
        $comboKapal = $oldKapal
            ? (string) old('kapal_label', '')
            : ($shipDraft
                ? trim(($shipDraft['name'] ?? '').(($shipDraft['hull_number'] ?? '') !== '' ? ' — '.$shipDraft['hull_number'] : ''))
                : '');
        $shipNameValue = $oldKapal ? (string) old('new_ship.name', '') : (string) ($shipDraft['name'] ?? '');
        $shipHullValue = $oldKapal ? (string) old('new_ship.hull_number', '') : (string) ($shipDraft['hull_number'] ?? '');
        $shipOwnerValue = $oldKapal ? (string) old('new_ship.owner_id', '') : (string) ($shipDraft['owner_id'] ?? '');
        $shipJenisValue = $oldKapal ? (string) old('new_ship.jenis_kapal', '') : (string) ($shipDraft['jenis_kapal'] ?? '');

        $modeAwal = $oldKapal
            ? (string) old('ship_mode', old('ship_id') ? 'master' : 'manual')
            : (($shipDraft !== null && ($shipDraft['id'] ?? null) === null) ? 'manual' : 'master');
        if (! in_array($modeAwal, ['master', 'manual'], true)) {
            $modeAwal = 'master';
        }

        $daftarJenisKapal = $jenisKapalOptions ?? config('opnam.jenis_kapal', []);
        if ($shipJenisValue !== '' && ! in_array($shipJenisValue, $daftarJenisKapal, true)) {
            $daftarJenisKapal[] = $shipJenisValue;
        }
    @endphp

    <style>
        .opnam-table th { font-size: 11px; }
        .opnam-table td { font-size: 12px; line-height: 1.35; vertical-align: top; }
        .opnam-table td.angka { white-space: nowrap; }
        .opnam-table.estimasi-table { min-width: 520px; }
        .opnam-table.estimasi-table th, .opnam-table.estimasi-table td { padding-left: 5px; padding-right: 5px; }
        .opnam-table.estimasi-table .col-pekerjaan { min-width: 170px; overflow-wrap: anywhere; }
        .two-col-wide { grid-template-columns: minmax(0, 2.5fr) minmax(240px, 1fr); }
        .two-col-wide > div { min-width: 0; }
        @media (max-width: 760px) { .two-col-wide { grid-template-columns: 1fr; } }
        .opnam-total { font-size: 14px; white-space: nowrap; }
        .item-row .tarif-dasar-row { font-size: 12px; }
        .item-row .tarif-harga, .item-row .item-amount { white-space: nowrap; }
    </style>

    <h1>Buat Opname</h1>
    <p class="subtitle">Catat detail inspeksi dan estimasi pekerjaan perbaikan kapal.</p>

    <div class="steps">
        @foreach ($steps as $n => $label)
            @php $class = 'step'.($n === $step ? ' active' : ($n < $step ? ' done' : '')); @endphp
            @if ($n <= $step)
                <a href="{{ route('petugas.opnams.create', ['step' => $n]) }}" class="{{ $class }}">
                    <span class="num">{{ $n < $step ? '✓' : $n }}</span>{{ $label }}
                </a>
            @else
                <span class="{{ $class }}"><span class="num">{{ $n }}</span>{{ $label }}</span>
            @endif
        @endforeach
    </div>

    @if ($errors->any())
        <div class="card" style="border-color:#fecaca; background:#fef2f2; color:#991b1b;">
            @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('petugas.opnams.store-step') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="step" value="{{ $step }}">

        <div class="{{ $step === 3 ? 'two-col two-col-wide' : 'two-col' }}">
            <div>
                @if ($step === 1)
                    <div class="card">
                        <h3 style="margin:0 0 4px;">01 &nbsp; Informasi Kapal</h3>
                        <p style="color:#64748b; font-size:12px; margin:0 0 16px;">Pilih salah satu: cari kapal terdaftar, atau isi data kapal secara manual.</p>
                        <div style="margin-bottom:14px;">
                            <label>Data Kapal *</label>
                            <div style="display:flex; gap:18px; flex-wrap:wrap; margin-top:6px;">
                                <label style="display:flex; align-items:center; gap:6px; font-weight:600; cursor:pointer;">
                                    <input type="radio" name="ship_mode" value="master" @checked($modeAwal === 'master')> Pilih dari data master
                                </label>
                                <label style="display:flex; align-items:center; gap:6px; font-weight:600; cursor:pointer;">
                                    <input type="radio" name="ship_mode" value="manual" @checked($modeAwal === 'manual')> Input manual
                                </label>
                            </div>
                        </div>

                        <div id="ship-master-panel" @if ($modeAwal === 'manual') style="display:none" @endif>
                            <label for="pilih-kapal">Cari / Pilih Kapal *</label>
                            <input id="pilih-kapal" type="text" name="kapal_label" list="daftar-kapal" autocomplete="off"
                                placeholder="Ketik atau pilih nama kapal..." value="{{ $comboKapal }}"
                                @required($modeAwal === 'master') @disabled($modeAwal === 'manual')>
                            <datalist id="daftar-kapal">
                                @foreach ($ships as $ship)
                                    <option value="{{ $ship->name }} — {{ $ship->hull_number }}"></option>
                                @endforeach
                            </datalist>
                            <input type="hidden" name="ship_id" id="ship-id" value="{{ $shipIdTerpilih }}">
                            <small style="color:#64748b;">Pilih kapal dari data master agar data kapal terisi otomatis.</small>
                            <div id="ship-master-hint" style="display:none; color:#b45309; font-size:12px; margin-top:6px;"></div>
                        </div>

                        <div id="ship-manual-panel" @if ($modeAwal === 'master') style="display:none" @endif>
                            <div class="grid">
                                <div><label for="ship-name">Nama Kapal *</label><input type="text" id="ship-name" name="new_ship[name]" maxlength="255" value="{{ $shipNameValue }}" @required($modeAwal === 'manual') @disabled($modeAwal === 'master')></div>
                                <div><label for="ship-hull">Nomor Lambung *</label><input type="text" id="ship-hull" name="new_ship[hull_number]" maxlength="255" value="{{ $shipHullValue }}" @required($modeAwal === 'manual') @disabled($modeAwal === 'master')></div>
                                <div><label for="ship-owner">Pemilik Kapal *</label>
                                    <select id="ship-owner" name="new_ship[owner_id]" @required($modeAwal === 'manual') @disabled($modeAwal === 'master')>
                                        <option value="">-- Pilih Pemilik --</option>
                                        @foreach ($owners as $owner)
                                            <option value="{{ $owner->id }}" @selected($shipOwnerValue === (string) $owner->id)>{{ $owner->name }}</option>
                                        @endforeach
                                    </select>
                                    @if ($owners->isEmpty())
                                        <small style="color:#b91c1c;">Belum ada pemilik. Tambahkan pemilik terlebih dahulu melalui menu Data Kapal.</small>
                                    @endif
                                </div>
                                <div><label for="ship-type">Jenis Kapal</label>
                                    <select id="ship-type" name="new_ship[jenis_kapal]" @disabled($modeAwal === 'master')>
                                        <option value="">-- Pilih Jenis --</option>
                                        @foreach ($daftarJenisKapal as $jenis)
                                            <option value="{{ $jenis }}" @selected($shipJenisValue === (string) $jenis)>{{ $jenis }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="grid" style="margin-top:12px;">
                            <div><label>Lokasi Pekerjaan *</label>
                                <select name="lokasi" required>
                                    <option value="Dock 01 — Graving Dock" @selected(old('lokasi', $draft['lokasi'] ?? '') === 'Dock 01 — Graving Dock')>Dock 01 — Graving Dock</option>
                                    <option value="Dock 02 — Floating Dock" @selected(old('lokasi', $draft['lokasi'] ?? '') === 'Dock 02 — Floating Dock')>Dock 02 — Floating Dock</option>
                                </select>
                            </div>
                            <div><label>Tanggal Opname *</label><input type="date" name="tanggal_opnam" required value="{{ old('tanggal_opnam', $draft['tanggal_opnam'] ?? '') }}"></div>
                        </div>
                        <div style="margin-top:12px;"><label>Catatan (opsional)</label><textarea name="catatan" rows="2" placeholder="Tambahkan catatan umum untuk opnam ini...">{{ old('catatan', $draft['catatan'] ?? '') }}</textarea></div>
                        <div class="info">ℹ️ Mode data master mengisi data kapal otomatis. Mode input manual dipakai untuk kapal yang belum terdaftar; kapal baru ditambahkan ke data master saat draft disimpan.</div>
                    </div>
                @elseif ($step === 2)
                    <div class="card">
                        <h3 style="margin:0 0 4px;">02 &nbsp; Detail Pekerjaan</h3>
                        <p style="color:#64748b; font-size:12px; margin:0 0 16px;">Tambahkan seluruh item pekerjaan berdasarkan hasil inspeksi.</p>
                        <div id="items"></div>
                        <button type="button" id="add-item" class="btn btn-light" style="width:100%; border-style:dashed;">+ &nbsp; Tambah Item Pekerjaan</button>
                    </div>
                @elseif ($step === 3)
                    <div class="card">
                        <h3 style="margin:0 0 4px;">03 &nbsp; Estimasi Biaya</h3>
                        <p style="color:#64748b; font-size:12px; margin:0 0 16px;">Periksa hasil perhitungan berdasarkan tarif yang berlaku.</p>
                        <div class="table-wrap">
                            <table class="opnam-table estimasi-table">
                                <thead><tr><th>PEKERJAAN</th><th>QTY</th><th>HARGA SATUAN</th><th>KETEBALAN (mm)</th><th>FAKTOR</th><th>SUBTOTAL</th></tr></thead>
                                <tbody>
                                    @foreach ($draft['items'] ?? [] as $item)
                                        <tr>
                                            <td class="col-pekerjaan"><strong>{{ $item['work_type_name'] }}</strong><br><small style="color:#94a3b8;">{{ $item['material_name'] }}</small></td>
                                            <td class="angka">{{ $formatAngka($item['volume']) }} {{ $item['unit_name'] }}</td>
                                            <td class="angka">{{ $rupiah($item['unit_price']) }}</td>
                                            <td class="angka">{{ filled($item['ketebalan'] ?? null) ? $item['ketebalan'].' mm' : '-' }}</td>
                                            <td class="angka">{{ $formatFaktor($item['faktor_kompleksitas'] ?? 1) }}</td>
                                            <td class="angka">{{ $rupiah($item['subtotal']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div style="text-align:right; padding:12px 8px; background:#f8fafc;">Total Estimasi Biaya &nbsp; <strong class="opnam-total" style="color:#1e3a8a;">{{ $rupiah($subtotalDraft) }}</strong></div>
                        <div class="info">🔒 Harga satuan default berasal dari tarif master. Item dengan sumber "Manual" memakai harga yang diinput Petugas untuk transaksi ini saja, disertai alasan.</div>
                    </div>
                @elseif ($step === 4)
                    <div class="card">
                        <h3 style="margin:0 0 4px;">04 &nbsp; Upload Bukti Pekerjaan</h3>
                        <p style="color:#64748b; font-size:12px; margin:0 0 16px;">Unggah foto kondisi kapal untuk mendukung hasil inspeksi.</p>
                        @forelse ($draft['items'] ?? [] as $item)
                            @php $uid = $item['uid'] ?? null; @endphp
                            @if ($uid)
                                <div class="card" style="background:#fff; margin-bottom:12px;">
                                    <strong>{{ $loop->iteration }}. {{ $item['work_type_name'] ?? 'Item Pekerjaan' }}</strong>
                                    <label class="dropzone" for="bukti-{{ $loop->iteration }}" style="margin-top:10px; padding:24px;">
                                        <div style="font-size:22px;">↑</div>
                                        <strong>Klik untuk mengunggah atau tarik file ke sini</strong><br>
                                        <small>JPG, PNG, atau PDF • Maksimal 10 MB per file</small>
                                        <input type="file" id="bukti-{{ $loop->iteration }}" name="bukti[{{ $uid }}][]" multiple accept=".jpg,.jpeg,.png,.pdf" style="display:none;">
                                    </label>
                                    <div class="selected-files" style="margin-top:8px; color:#475569; font-size:12px;"></div>
                                    @if (! empty($draft['uploads'][$uid]))
                                        <ul style="margin-top:10px; color:#475569;">
                                            @foreach ($draft['uploads'][$uid] as $upload)
                                                <li>{{ $upload['original_name'] }} ({{ number_format($upload['file_size'] / 1024, 0) }} KB)</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            @endif
                        @empty
                            <p style="color:#94a3b8;">Belum ada item pekerjaan.</p>
                        @endforelse
                    </div>
                @else
                    <div class="card">
                        <h3 style="margin:0 0 4px;">05 &nbsp; Final Review</h3>
                        <p style="color:#64748b; font-size:12px; margin:0 0 16px;">Pastikan seluruh informasi sudah benar sebelum disimpan.</p>

                        <div class="card" style="background:#fff;">
                            <div style="display:flex; justify-content:space-between;"><strong>Informasi Kapal</strong><a href="{{ route('petugas.opnams.create', ['step' => 1]) }}">Ubah</a></div>
                            <div class="grid" style="margin-top:10px;">
                                <div><small style="color:#64748b;">Nama Kapal</small><br><strong>{{ $shipDraft['name'] ?? '-' }}</strong></div>
                                <div><small style="color:#64748b;">Nomor Lambung</small><br><strong>{{ $shipDraft['hull_number'] ?? '-' }}</strong></div>
                                <div><small style="color:#64748b;">Pemilik</small><br><strong>{{ $shipDraft['owner_name'] ?? '-' }}</strong></div>
                                <div><small style="color:#64748b;">Jenis Kapal</small><br><strong>{{ $shipDraft['jenis_kapal'] ?? '-' }}</strong></div>
                                <div><small style="color:#64748b;">Lokasi Pekerjaan</small><br><strong>{{ $draft['lokasi'] ?? '-' }}</strong></div>
                                <div><small style="color:#64748b;">Tanggal Opname</small><br><strong>{{ $draft['tanggal_opnam'] ?? '-' }}</strong></div>
                                <div><small style="color:#64748b;">Catatan</small><br><strong>{{ $draft['catatan'] ?? '-' }}</strong></div>
                            </div>
                        </div>

                        <div class="card" style="background:#fff;">
                            <div style="display:flex; justify-content:space-between;"><strong>Detail Pekerjaan</strong><a href="{{ route('petugas.opnams.create', ['step' => 2]) }}">Ubah</a></div>
                            @foreach ($draft['items'] ?? [] as $i => $item)
                                <div style="display:flex; justify-content:space-between; gap:12px; margin-top:10px;">
                                    <div style="min-width:0;"><strong>{{ $i + 1 }}. {{ $item['work_type_name'] }}</strong><br><small style="color:#94a3b8;">{{ $formatAngka($item['volume']) }} {{ $item['unit_name'] }} • {{ $item['material_name'] }} • Ketebalan {{ filled($item['ketebalan'] ?? null) ? $item['ketebalan'].' mm' : '-' }} • Faktor kompleksitas {{ $formatFaktor($item['faktor_kompleksitas'] ?? 1) }}</small></div>
                                    <strong style="white-space:nowrap; flex-shrink:0;">{{ $rupiah($item['subtotal']) }}</strong>
                                </div>
                            @endforeach
                        </div>

                        <div class="card" style="background:#fff;">
                            <div style="display:flex; justify-content:space-between;"><strong>Bukti Pekerjaan</strong><a href="{{ route('petugas.opnams.create', ['step' => 4]) }}">Ubah</a></div>
                            <p style="color:#64748b;">{{ count($draft['uploads'] ?? []) }} file bukti akan dikirim bersama pengajuan.</p>
                        </div>
                    </div>
                @endif
            </div>

            <div>
                @include('opnams._summary')
            </div>
        </div>

        <div class="card" style="display:flex; justify-content:space-between; align-items:center;">
            @if ($step > 1)
                <a class="btn btn-light" href="{{ route('petugas.opnams.create', ['step' => $step - 1]) }}">Kembali</a>
            @else
                <span></span>
            @endif

            @if ($step === 5)
                <div style="display:flex; gap:8px;">
                    <button type="submit" class="btn btn-light">Simpan Draft</button>
                    <button type="submit" name="aksi" value="kirim" class="btn btn-primary"
                            onclick="return confirm('Kirim opnam ini untuk ditinjau Admin? Setelah dikirim, item tidak lagi dapat diubah.')">Kirim untuk Review</button>
                </div>
            @else
                <button type="submit" class="btn btn-primary">Lanjutkan →</button>
            @endif
        </div>
    </form>
@endsection

@push('scripts')
    @php
        $shipJson = $ships->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'hull' => $s->hull_number, 'owner_id' => $s->owner_id, 'owner' => $s->owner?->name ?? '', 'type' => $s->jenis_kapal ?? ''])->values();
        $categoryJson = $categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values();
        $typeJson = $workTypes->map(fn ($t) => ['id' => $t->id, 'category' => $t->work_category_id, 'name' => $t->name])->values();
        $materialJson = $materialSpecs->map(fn ($m) => ['id' => $m->id, 'type' => $m->work_type_id, 'name' => $m->name])->values();
        $unitJson = $units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values();
        $tariffJson = $tariffs->map(fn ($t) => ['material' => $t->material_spec_id, 'unit' => $t->unit_id, 'price' => (float) $t->price, 'effective_from' => (string) $t->effective_from])->values();
        $faktorKetebalanJson = config('opnam.faktor_ketebalan');
        $faktorKompleksitasJson = config('opnam.faktor_kompleksitas');
    @endphp
    <script>
        const ships = @json($shipJson);
        const categories = @json($categoryJson);
        const types = @json($typeJson);
        const materials = @json($materialJson);
        const units = @json($unitJson);
        const tariffs = @json($tariffJson);
        const faktorKetebalan = @json($faktorKetebalanJson);
        const faktorKompleksitas = @json($faktorKompleksitasJson);
        const draftItems = @json(old('items', $draft['items'] ?? []));
        // Tanggal opnam diambil dari session draft supaya tetap tersedia di
        // langkah 2-5, tempat input tanggal tidak dirender.
        const tanggalOpnamDariDraft = @json($tanggalOpnam ?? null);
        const tanggalOpnamInput = document.querySelector('input[name="tanggal_opnam"]');
        const tanggalEfektif = () => tanggalOpnamInput?.value
            || tanggalOpnamDariDraft
            || new Date().toISOString().slice(0, 10);
        const tarifBerlaku = () => {
            const tanggal = tanggalEfektif();
            return tariffs.filter((t) => String(t.effective_from).slice(0, 10) <= tanggal);
        };

        const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const rupiah = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID');
        const formatFaktor = (n) => Number(n || 1).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + 'x';
        const options = (list, selected, valueKey, labelKey, filter) => list
            .filter(filter || (() => true))
            .map((o) => `<option value="${o[valueKey]}" ${String(o[valueKey]) === String(selected) ? 'selected' : ''}>${esc(o[labelKey])}</option>`)
            .join('');

        // Satuan mengikuti material yang dipilih dan tarif yang berlaku,
        // sehingga hanya satuan yang punya tarif yang muncul. Nama satuan
        // bebas sesuai master Anisa, tidak dibatasi m² atau m.
        const unitOptions = (material, selected) => {
            const tarifMaterial = material
                ? tarifBerlaku()
                    .filter((t) => String(t.material) === String(material))
                    .map((t) => ({ id: t.unit, name: units.find((u) => String(u.id) === String(t.unit))?.name || '' }))
                    .filter((u, i, arr) => arr.findIndex((x) => x.name === u.name) === i)
                : units;
            const daftar = material && tarifMaterial.length ? tarifMaterial : units;
            return '<option value="">-- Pilih --</option>' + daftar
                .map((o) => `<option value="${o.id}" ${String(o.id) === String(selected) ? 'selected' : ''}>${esc(o.name)}</option>`)
                .join('');
        };

        // Mode kapal: Petugas memilih salah satu, cari dari data master atau
        // input manual. Hanya panel yang aktif yang ikut divalidasi/dikirim.
        const shipCombo = document.getElementById('pilih-kapal');
        if (shipCombo) {
            const shipIdInput = document.getElementById('ship-id');
            const shipNameInput = document.getElementById('ship-name');
            const shipHullInput = document.getElementById('ship-hull');
            const shipOwnerInput = document.getElementById('ship-owner');
            const shipTypeInput = document.getElementById('ship-type');
            const masterPanel = document.getElementById('ship-master-panel');
            const manualPanel = document.getElementById('ship-manual-panel');
            const masterHint = document.getElementById('ship-master-hint');
            const modeRadios = document.querySelectorAll('input[name="ship_mode"]');
            const labelKapal = (ship) => `${ship.name} — ${ship.hull}`;

            const cariKapal = (teks) => {
                const cari = String(teks || '').trim().toLowerCase();
                if (!cari) return null;

                const persis = ships.find((ship) => labelKapal(ship).toLowerCase() === cari);
                if (persis) return persis;

                const namaSama = ships.filter((ship) => String(ship.name).toLowerCase() === cari);
                return namaSama.length === 1 ? namaSama[0] : null;
            };

            const aturMode = (mode) => {
                const manual = mode === 'manual';

                masterPanel.style.display = manual ? 'none' : '';
                manualPanel.style.display = manual ? '' : 'none';

                shipCombo.disabled = manual;
                shipCombo.required = !manual;

                shipNameInput.disabled = !manual;
                shipHullInput.disabled = !manual;
                shipOwnerInput.disabled = !manual;
                shipTypeInput.disabled = !manual;
                shipNameInput.required = manual;
                shipHullInput.required = manual;
                shipOwnerInput.required = manual;

                if (manual) {
                    shipIdInput.value = '';
                    masterHint.style.display = 'none';
                }
            };

            const periksaKapalMaster = () => {
                const ship = cariKapal(shipCombo.value);
                shipIdInput.value = ship ? ship.id : '';

                if (shipCombo.value.trim() !== '' && !ship) {
                    masterHint.textContent = 'Kapal tidak ditemukan di data master. Pilih "Input manual" untuk mengisi data kapal baru.';
                    masterHint.style.display = '';
                } else {
                    masterHint.style.display = 'none';
                }
            };

            const modeAwalTampil = document.querySelector('input[name="ship_mode"]:checked')?.value || 'master';
            aturMode(modeAwalTampil);

            if (modeAwalTampil === 'master' && !shipIdInput.value && shipCombo.value.trim() !== '') {
                periksaKapalMaster();
            }

            modeRadios.forEach((radio) => {
                radio.addEventListener('change', () => {
                    if (!radio.checked) return;

                    const cocok = cariKapal(shipCombo.value);
                    aturMode(radio.value);

                    if (radio.value === 'manual' && !shipNameInput.value) {
                        shipNameInput.value = cocok ? cocok.name : shipCombo.value.trim();
                    }

                    if (radio.value === 'master') {
                        periksaKapalMaster();
                    }
                });
            });

            shipCombo.addEventListener('input', () => {
                if (shipCombo.disabled) return;
                periksaKapalMaster();
            });
        }

        const container = document.getElementById('items');
        if (container) {
            const allUnitOptions = (selected) => '<option value="">-- Pilih --</option>' + units
                .map((unit) => `<option value="${unit.id}" ${String(unit.id) === String(selected) ? 'selected' : ''}>${esc(unit.name)}</option>`)
                .join('');

            const widget = (i, title, key, idField, manualField, list, data, filter) => {
                const mode = data?.[key + '_mode'] || 'master';
                return `<div class="data-choice" data-key="${key}">
                    <label>${title} *</label>
                    <select class="data-mode" name="items[${i}][${key}_mode]" aria-label="Sumber ${title}">
                        <option value="master" ${mode === 'master' ? 'selected' : ''}>Pilih dari master</option>
                        <option value="manual" ${mode === 'manual' ? 'selected' : ''}>Input manual</option>
                    </select>
                    <select class="master-value" data-key="${key}" name="items[${i}][${idField}]">
                        <option value="">-- Pilih --</option>${options(list, data?.[idField], 'id', 'name', filter)}
                    </select>
                    <input type="text" class="manual-value" name="items[${i}][${manualField}]" maxlength="255" placeholder="Ketik ${title.toLowerCase()}..." value="${esc(data?.[manualField] ?? '')}">
                </div>`;
            };

            function renderRelatedOptions(row) {
                const categoryWidget = row.querySelector('[data-key="work_category"]');
                const categoryId = categoryWidget.querySelector('.data-mode').value === 'master'
                    ? categoryWidget.querySelector('.master-value').value
                    : '';
                const typeWidget = row.querySelector('[data-key="work_type"]');
                const typeSelect = typeWidget.querySelector('.master-value');
                const selectedType = typeSelect.value;
                typeSelect.innerHTML = '<option value="">-- Pilih --</option>' + options(
                    types, selectedType, 'id', 'name',
                    (type) => !categoryId || String(type.category) === String(categoryId),
                );

                const typeId = typeWidget.querySelector('.data-mode').value === 'master' ? typeSelect.value : '';
                const materialWidget = row.querySelector('[data-key="material_spec"]');
                const materialSelect = materialWidget.querySelector('.master-value');
                const selectedMaterial = materialSelect.value;
                materialSelect.innerHTML = '<option value="">-- Pilih --</option>' + options(
                    materials, selectedMaterial, 'id', 'name',
                    (material) => !typeId || String(material.type) === String(typeId),
                );

                const unitWidget = row.querySelector('[data-key="unit"]');
                const unitSelect = unitWidget.querySelector('.master-value');
                const selectedUnit = unitSelect.value;
                const hasManualData = [...row.querySelectorAll('.data-mode')].some((mode) => mode.value === 'manual');
                unitSelect.innerHTML = materialWidget.querySelector('.data-mode').value === 'master' && !hasManualData
                    ? unitOptions(materialSelect.value, selectedUnit)
                    : allUnitOptions(selectedUnit);
            }

            function updateDataMode(row) {
                const modeFor = (key) => row.querySelector(`[data-key="${key}"] .data-mode`);
                if (modeFor('work_category')?.value === 'manual' && modeFor('work_type')?.value !== 'manual') {
                    modeFor('work_type').value = 'manual';
                }
                if (modeFor('work_type')?.value === 'manual' && modeFor('material_spec')?.value !== 'manual') {
                    modeFor('material_spec').value = 'manual';
                }
                row.querySelectorAll('.data-choice').forEach((choice) => {
                    const manual = choice.querySelector('.data-mode').value === 'manual';
                    const masterValue = choice.querySelector('.master-value');
                    const manualValue = choice.querySelector('.manual-value');
                    if (manual && !manualValue.value.trim() && masterValue.value) {
                        manualValue.value = masterValue.selectedOptions[0]?.textContent.trim() || '';
                    }
                    masterValue.disabled = manual;
                    masterValue.required = !manual;
                    manualValue.disabled = !manual;
                    manualValue.required = manual;
                    masterValue.style.display = manual ? 'none' : '';
                    manualValue.style.display = manual ? '' : 'none';
                });

                const hasManualData = [...row.querySelectorAll('.data-mode')].some((mode) => mode.value === 'manual');
                const manualPrice = row.querySelector('.harga-mode[value="manual"]');
                const masterPrice = row.querySelector('.harga-mode[value="master"]');
                if (hasManualData && manualPrice) {
                    manualPrice.checked = true;
                    if (masterPrice) masterPrice.disabled = true;
                } else if (masterPrice) {
                    masterPrice.disabled = false;
                }

                const note = row.querySelector('.manual-data-note');
                if (note) note.style.display = hasManualData ? '' : 'none';
                aturHarga(row);
            }

            function tarifPembanding(row) {
                if ([...row.querySelectorAll('.data-mode')].some((mode) => mode.value === 'manual')) return null;
                const material = row.querySelector('[data-key="material_spec"] .master-value').value;
                const unit = row.querySelector('[data-key="unit"] .master-value').value;
                return tarifBerlaku().find((t) => String(t.material) === material && String(t.unit) === unit);
            }

            function hargaAktif(row) {
                const mode = row.querySelector('.harga-mode:checked')?.value || 'master';
                if (mode === 'manual') {
                    const value = row.querySelector('.harga-manual')?.value;
                    return value === '' ? null : Number(value);
                }
                const tariff = tarifPembanding(row);
                return tariff ? tariff.price : null;
            }

            function aturHarga(row) {
                const manual = (row.querySelector('.harga-mode:checked')?.value || 'master') === 'manual';
                const panel = row.querySelector('.harga-manual-wrap');
                const catatan = row.querySelector('.catatan-tambahan-wrap');
                if (panel) panel.style.display = manual ? '' : 'none';
                if (catatan) catatan.style.display = manual ? 'none' : '';
                const hargaInput = row.querySelector('.harga-manual');
                const alasanInput = row.querySelector('.alasan-harga');
                if (hargaInput) hargaInput.required = manual;
                if (alasanInput) alasanInput.required = manual;
                row.querySelectorAll('.harga-mode-label').forEach((label) => {
                    const aktif = label.querySelector('input').checked;
                    label.style.background = aktif ? '#dbeafe' : '#fff';
                    label.style.color = aktif ? '#1d4ed8' : '#475569';
                });
            }

            function updateItemTariffRow(row) {
                const unitWidget = row.querySelector('[data-key="unit"]');
                const unitName = unitWidget.querySelector('.data-mode').value === 'manual'
                    ? unitWidget.querySelector('.manual-value').value
                    : units.find((u) => String(u.id) === unitWidget.querySelector('.master-value').value)?.name || '';
                const volume = Number(row.querySelector('.volume').value || 0);
                const kompleksitas = row.querySelector('.kompleksitas:checked')?.value || 'low';
                const ketebalan = row.querySelector('.ketebalan').value;
                const faktorTebal = faktorKetebalan[ketebalan] ?? 1;
                const faktorKompleks = faktorKompleksitas[kompleksitas] ?? 1;
                const unitPrice = hargaAktif(row);
                const manual = (row.querySelector('.harga-mode:checked')?.value || 'master') === 'manual';
                const subtotal = unitPrice === null ? null : unitPrice * volume * faktorTebal * faktorKompleks;
                const target = row.querySelector('.tarif-dasar-row');
                if (!target) return;
                target.querySelector('.tarif-harga').textContent = unitPrice === null ? 'Belum diisi' : rupiah(unitPrice);
                target.querySelector('.sumber-harga').textContent = manual ? 'Manual' : 'Master';
                target.querySelector('.tarif-satuan').textContent = unitName;
                target.querySelector('.faktor-badge').textContent = `Kompleksitas ${kompleksitas}: ${formatFaktor(faktorKompleks)}`;
                target.querySelector('.item-amount').textContent = subtotal === null ? 'Isi harga manual' : rupiah(subtotal);
            }

            function updateSummary() {
                let total = 0;
                let dasar = 0;
                container.querySelectorAll('.item-row').forEach((row) => {
                    updateItemTariffRow(row);
                    const volume = Number(row.querySelector('.volume').value || 0);
                    const kompleksitas = row.querySelector('.kompleksitas:checked')?.value || 'low';
                    const ketebalan = row.querySelector('.ketebalan').value;
                    const faktorTebal = faktorKetebalan[ketebalan] ?? 1;
                    const faktorKompleks = faktorKompleksitas[kompleksitas] ?? 1;
                    const harga = hargaAktif(row);
                    if (harga === null) return;
                    dasar += harga * volume;
                    total += harga * volume * faktorTebal * faktorKompleks;
                });
                document.getElementById('item-count').textContent = container.querySelectorAll('.item-row').length + ' item';
                document.getElementById('subtotal').textContent = rupiah(dasar);
                document.getElementById('faktor-penyesuaian').textContent = rupiah(total - dasar);
                document.getElementById('total').textContent = rupiah(total);
            }

            function updateKompleksitasStyle(row) {
                row.querySelectorAll('.kompleksitas-label').forEach((label) => {
                    const aktif = label.querySelector('input').checked;
                    label.style.background = aktif ? '#dbeafe' : '#fff';
                    label.style.color = aktif ? '#1d4ed8' : '#475569';
                });
            }

            function renumber() {
                container.querySelectorAll('.item-row').forEach((row, i) => {
                    row.dataset.index = i;
                    row.querySelectorAll('[name]').forEach((el) => {
                        el.name = el.name.replace(/items\[\d+\]/, `items[${i}]`);
                    });
                    row.querySelector('.item-title').textContent = `Item Pekerjaan ${i + 1}`;
                });
                updateSummary();
            }

            function addItem(data) {
                const i = container.querySelectorAll('.item-row').length;
                const uid = data?.uid || 'item-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 7);
                const row = document.createElement('div');
                row.className = 'card item-row';
                row.dataset.index = i;
                row.style.background = '#f8fafc';
                row.innerHTML = `
                    <input type="hidden" name="items[${i}][uid]" value="${esc(uid)}">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                        <strong class="item-title">Item Pekerjaan ${i + 1}</strong>
                        <button type="button" class="btn btn-light remove-item" style="padding:5px 10px;">Hapus</button>
                    </div>
                    <div class="grid">
                        ${widget(i, 'Kategori Pekerjaan', 'work_category', 'work_category_id', 'work_category_manual', categories, data)}
                        ${widget(i, 'Jenis Pekerjaan', 'work_type', 'work_type_id', 'work_type_manual', types, data, (t) => !data?.work_category_id || String(t.category) === String(data.work_category_id))}
                        ${widget(i, 'Material', 'material_spec', 'material_spec_id', 'material_spec_manual', materials, data, (m) => !data?.work_type_id || String(m.type) === String(data.work_type_id))}
                        ${widget(i, 'Satuan', 'unit', 'unit_id', 'unit_manual', units, data)}
                        <div><label>Kuantitas *</label>
                            <input type="number" name="items[${i}][volume]" class="volume" step="0.01" min="0" required value="${esc(data?.volume ?? '')}">
                        </div>
                        <div><label>Ketebalan Pelat (mm)</label>
                            <input type="number" name="items[${i}][ketebalan]" class="ketebalan" min="0" value="${esc(data?.ketebalan ?? '')}">
                        </div>
                        <div><label>Kompleksitas Pekerjaan *</label>
                            <div style="display:flex; border:1px solid #cbd5e1; border-radius:6px; overflow:hidden;">
                                ${['low', 'medium', 'high'].map((k) => {
                                    const aktif = (data?.kompleksitas ?? 'low') === k;
                                    return `<label class="kompleksitas-label" style="flex:1; text-align:center; padding:8px 0; cursor:pointer; font-size:12px; font-weight:600; background:${aktif ? '#dbeafe' : '#fff'}; color:${aktif ? '#1d4ed8' : '#475569'};">
                                        <input type="radio" name="items[${i}][kompleksitas]" value="${k}" class="kompleksitas" ${aktif ? 'checked' : ''} style="display:none;">
                                        ${k.charAt(0).toUpperCase() + k.slice(1)}
                                    </label>`;
                                }).join('')}
                            </div>
                        </div>
                        <div><label>Sumber Harga *</label>
                            <div class="manual-data-note info" style="display:none;">Data pekerjaan manual tidak memakai tarif master. Masukkan harga satuan dan alasan; data hanya disimpan sebagai snapshot transaksi.</div>
                            <div style="display:flex; border:1px solid #cbd5e1; border-radius:6px; overflow:hidden;">
                                ${['master', 'manual'].map((m) => {
                                    const aktif = (data?.price_source ?? 'master') === m;
                                    return `<label class="harga-mode-label" style="flex:1; text-align:center; padding:8px 0; cursor:pointer; font-size:12px; font-weight:600; background:${aktif ? '#dbeafe' : '#fff'}; color:${aktif ? '#1d4ed8' : '#475569'};">
                                        <input type="radio" name="items[${i}][price_source]" value="${m}" class="harga-mode" ${aktif ? 'checked' : ''} style="display:none;">
                                        ${m === 'master' ? 'Tarif Master' : 'Input Manual'}
                                    </label>`;
                                }).join('')}
                            </div>
                        </div>
                    </div>
                    <div class="harga-manual-wrap" style="margin-top:12px;">
                        <div><label>Harga Satuan Manual *</label>
                            <input type="number" name="items[${i}][harga_manual]" class="harga-manual" step="0.01" min="0" value="${esc((data?.price_source ?? 'master') === 'manual' ? data?.unit_price ?? '' : '')}">
                        </div>
                        <div style="margin-top:8px;"><label>Alasan Harga Manual *</label>
                            <textarea name="items[${i}][alasan_harga]" class="alasan-harga" rows="2" placeholder="Wajib diisi, meski nominal sama dengan tarif master...">${esc((data?.price_source ?? 'master') === 'manual' ? data?.catatan_tambahan ?? '' : '')}</textarea>
                        </div>
                    </div>
                    <div style="margin-top:12px;"><label>Deskripsi Pekerjaan *</label>
                        <textarea name="items[${i}][description]" rows="2" required placeholder="Jelaskan lokasi dan lingkup pekerjaan...">${esc(data?.description ?? '')}</textarea>
                    </div>
                    <div class="catatan-tambahan-wrap" style="margin-top:12px;"><label>Catatan Tambahan</label>
                        <textarea name="items[${i}][catatan_tambahan]" rows="2" placeholder="Tambahkan catatan bila diperlukan...">${esc(data?.catatan_tambahan ?? '')}</textarea>
                    </div>
                    <div class="tarif-dasar-row" style="display:flex; justify-content:space-between; align-items:center; margin-top:10px; padding:8px; background:#f8fafc; border-radius:6px; font-size:12px;">
                        <span>Harga satuan <span class="sumber-harga">${(data?.price_source ?? 'master') === 'manual' ? 'Manual' : 'Master'}</span>: <span class="tarif-harga">${rupiah(data?.unit_price ?? 0)}</span> / <span class="tarif-satuan">${esc(data?.unit_name || '')}</span>
                            <span class="faktor-badge" style="background:#fef3c7; color:#92400e; padding:2px 6px; border-radius:999px; margin-left:6px;">Faktor ${esc(data?.kompleksitas || 'low')}: ${formatFaktor(data?.faktor ?? 1)}</span>
                        </span>
                        <strong class="item-amount">${rupiah((data?.subtotal || 0) + (data?.adjustment || 0))}</strong>
                    </div>`;
                container.appendChild(row);
                renderRelatedOptions(row);
                updateDataMode(row);
                updateKompleksitasStyle(row);
                aturHarga(row);
                updateSummary();
            }

            document.getElementById('add-item').addEventListener('click', () => addItem(null));

            container.addEventListener('click', (e) => {
                if (e.target.classList.contains('remove-item')) {
                    e.target.closest('.item-row').remove();
                    renumber();
                }
            });

            container.addEventListener('change', (e) => {
                const row = e.target.closest('.item-row');
                if (!row) return;
                if (e.target.classList.contains('data-mode')) {
                    updateDataMode(row);
                    renderRelatedOptions(row);
                }
                if (e.target.classList.contains('master-value')) {
                    renderRelatedOptions(row);
                }
                if (e.target.classList.contains('kompleksitas')) {
                    updateKompleksitasStyle(row);
                }
                if (e.target.classList.contains('harga-mode')) {
                    aturHarga(row);
                }
                updateSummary();
            });

            container.addEventListener('input', updateSummary);
            if (tanggalOpnamInput) {
                tanggalOpnamInput.addEventListener('change', updateSummary);
            }

            if (draftItems.length) {
                draftItems.forEach((item) => addItem(item));
            } else {
                addItem(null);
            }
        }

        document.querySelectorAll('.dropzone').forEach((zone) => {
            const input = zone.querySelector('input[type=file]');
            if (!input) return;
            const list = zone.parentElement.querySelector('.selected-files');
            const renderNames = () => {
                if (list) {
                    list.textContent = input.files.length
                        ? [...input.files].map((file) => file.name).join(', ')
                        : '';
                }
            };

            zone.addEventListener('dragenter', (e) => {
                e.preventDefault();
                zone.classList.add('dragover');
            });
            zone.addEventListener('dragover', (e) => {
                e.preventDefault();
                zone.classList.add('dragover');
            });
            zone.addEventListener('dragleave', (e) => {
                e.preventDefault();
                zone.classList.remove('dragover');
            });
            zone.addEventListener('drop', (e) => {
                e.preventDefault();
                e.stopPropagation();
                zone.classList.remove('dragover');
                const transfer = new DataTransfer();
                [...(e.dataTransfer?.files || [])].forEach((file) => transfer.items.add(file));
                input.files = transfer.files;
                renderNames();
            });
            input.addEventListener('change', renderNames);
        });
    </script>
@endpush
