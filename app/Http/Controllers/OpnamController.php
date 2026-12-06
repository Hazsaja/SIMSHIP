<?php

namespace App\Http\Controllers;

use App\Models\MaterialSpec;
use App\Models\Opnam;
use App\Models\OpnamAttachment;
use App\Models\OpnamItem;
use App\Models\Owner;
use App\Models\Ship;
use App\Models\Tariff;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkCategory;
use App\Models\WorkType;
use App\Services\OpnamCostCalculator;
use App\Services\OpnamNumberGenerator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OpnamController extends Controller
{
    private const SESSION_KEY = 'opnam_draft';

    public function __construct(
        private readonly OpnamCostCalculator $calculator,
        private readonly OpnamNumberGenerator $numberGenerator,
    ) {}

    public function index(Request $request): View
    {
        $statuses = [
            Opnam::STATUS_DRAFT,
            Opnam::STATUS_MENUNGGU_REVIEW,
            Opnam::STATUS_PERLU_REVISI,
            Opnam::STATUS_MENUNGGU_APPROVAL_DIREKSI,
            Opnam::STATUS_DITOLAK,
            Opnam::STATUS_DISETUJUI,
            Opnam::STATUS_DOKUMEN_TERBIT,
        ];

        $query = Opnam::query()->with(['ship', 'creator']);

        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $query->where(function ($builder) use ($q) {
                $builder->where('opnam_number', 'like', "%{$q}%")
                    ->orWhereHas('ship', function ($shipQuery) use ($q) {
                        $shipQuery->where('name', 'like', "%{$q}%")
                            ->orWhere('hull_number', 'like', "%{$q}%");
                    });
            });
        }

        $status = (string) $request->query('status', '');
        if (in_array($status, $statuses, true)) {
            $query->where('status', $status);
        }

        $operator = (string) $request->query('operator', '');
        if (ctype_digit($operator)) {
            $query->where('created_by', (int) $operator);
        }

        $dari = trim((string) $request->query('tanggal_dari', ''));
        if ($dari !== '') {
            $query->whereDate('tanggal_opnam', '>=', $dari);
        }

        $sampai = trim((string) $request->query('tanggal_sampai', ''));
        if ($sampai !== '') {
            $query->whereDate('tanggal_opnam', '<=', $sampai);
        }

        $opnams = $query->orderByDesc('tanggal_opnam')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $operators = User::where('role', 'petugas')->orderBy('name')->get();

        return view('opnams.index', compact('opnams', 'statuses', 'operators'));
    }

    /**
     * AD-05: detail opnam bersifat baca saja. Tidak memuat aksi review/approval
     * karena itu bagian dari modul Hazel (AD-06 dan seterusnya).
     */
    public function show(Opnam $opnam): View
    {
        $opnam->load([
            'ship.owner',
            'creator',
            'items.tariff.unit',
            'items.tariff.materialSpec' => fn ($query) => $query->withTrashed()->with([
                'workType' => fn ($typeQuery) => $typeQuery->withTrashed()->with([
                    'workCategory' => fn ($categoryQuery) => $categoryQuery->withTrashed(),
                ]),
            ]),
            'items.attachments',
        ]);

        return view('opnams.show', compact('opnam'))
            ->with('backRoute', route('admin.opnams.index'));
    }

    public function showPetugas(Opnam $opnam): View
    {
        if ($opnam->created_by !== auth()->id()) {
            abort(403, 'Anda tidak memiliki akses ke opnam ini.');
        }

        $opnam->load([
            'ship.owner',
            'creator',
            'items.tariff.unit',
            'items.tariff.materialSpec' => fn ($query) => $query->withTrashed()->with([
                'workType' => fn ($typeQuery) => $typeQuery->withTrashed()->with([
                    'workCategory' => fn ($categoryQuery) => $categoryQuery->withTrashed(),
                ]),
            ]),
            'items.attachments',
        ]);

        return view('opnams.show', compact('opnam'))
            ->with('backRoute', route('petugas.opnams.index'));
    }

    /**
     * PT-07: mengajukan draft tersimpan ke Admin. Hanya pemiliknya pada status draft.
     */
    public function submit(Opnam $opnam): RedirectResponse
    {
        $this->pastikanDraftMilikSendiri($opnam);

        $this->ajukan($opnam);

        return redirect()->route('petugas.opnams.index')
            ->with('status', "Opnam {$opnam->opnam_number} berhasil dikirim untuk review.");
    }

    public function indexMine(Request $request): View
    {
        $statuses = [
            Opnam::STATUS_DRAFT,
            Opnam::STATUS_MENUNGGU_REVIEW,
            Opnam::STATUS_PERLU_REVISI,
            Opnam::STATUS_MENUNGGU_APPROVAL_DIREKSI,
            Opnam::STATUS_DITOLAK,
            Opnam::STATUS_DISETUJUI,
            Opnam::STATUS_DOKUMEN_TERBIT,
        ];

        $query = Opnam::query()->where('created_by', auth()->id())->with('ship');

        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $query->where(function ($builder) use ($q) {
                $builder->where('opnam_number', 'like', "%{$q}%")
                    ->orWhereHas('ship', function ($shipQuery) use ($q) {
                        $shipQuery->where('name', 'like', "%{$q}%")
                            ->orWhere('hull_number', 'like', "%{$q}%");
                    });
            });
        }

        $status = (string) $request->query('status', '');
        if (in_array($status, $statuses, true)) {
            $query->where('status', $status);
        }

        $dari = trim((string) $request->query('tanggal_dari', ''));
        if ($dari !== '') {
            $query->whereDate('tanggal_opnam', '>=', $dari);
        }

        $sampai = trim((string) $request->query('tanggal_sampai', ''));
        if ($sampai !== '') {
            $query->whereDate('tanggal_opnam', '<=', $sampai);
        }

        $opnams = $query->orderByDesc('tanggal_opnam')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('opnams.mine', compact('opnams', 'statuses'));
    }

    public function create(Request $request): View
    {
        $step = max(1, min(5, (int) $request->query('step', 1)));
        $draft = session(self::SESSION_KEY, $this->emptyDraft());

        return view('opnams.create', [
            'step' => $step,
            'draft' => $draft,
            'tanggalOpnam' => $draft['tanggal_opnam'] ?? null,
            'shipDraft' => $this->shipDraft($draft),
            'ships' => Ship::with('owner')->orderBy('name')->get(),
            'owners' => Owner::orderBy('name')->get(),
            'jenisKapalOptions' => config('opnam.jenis_kapal', []),
            'categories' => WorkCategory::orderBy('name')->get(),
            'workTypes' => WorkType::orderBy('name')->get(),
            'materialSpecs' => MaterialSpec::orderBy('name')->get(),
            // Kirim seluruh satuan; pratinjau JS yang menyaring berdasarkan
            // material dan tarif berlaku. Jangan di-unique_by_name karena
            // tarif bisa merujuk ke satuan duplikat (mis. dua baris "m²").
            'units' => Unit::orderBy('id')->get(),
            'tariffs' => Tariff::orderByDesc('effective_from')->get(),
        ]);
    }

    public function storeStep(Request $request): RedirectResponse
    {
        $step = (int) $request->input('step', 1);
        $draft = session(self::SESSION_KEY, $this->emptyDraft());

        switch ($step) {
            case 1:
                // Petugas memilih salah satu: kapal master atau isian manual.
                // Tanpa ship_mode (mis. klien lama), mode diturunkan dari ship_id.
                $modeKapal = (string) $request->input('ship_mode', '');
                $modeKapal = in_array($modeKapal, ['master', 'manual'], true)
                    ? $modeKapal
                    : ($request->filled('ship_id') ? 'master' : 'manual');

                $aturanKapal = [
                    'ship_mode' => ['nullable', Rule::in(['master', 'manual'])],
                    'ship_id' => $modeKapal === 'master'
                        ? ['required', 'integer', 'exists:ships,id']
                        : ['nullable'],
                    'new_ship.jenis_kapal' => [
                        'nullable',
                        'string',
                        Rule::in(config('opnam.jenis_kapal', [])),
                    ],
                ];

                if ($modeKapal === 'manual') {
                    $aturanKapal += [
                        'new_ship.name' => ['required', 'string', 'max:255'],
                        'new_ship.hull_number' => [
                            'required',
                            'string',
                            'max:255',
                            Rule::unique('ships', 'hull_number'),
                        ],
                        'new_ship.owner_id' => [
                            'required',
                            'integer',
                            Rule::exists('owners', 'id')->whereNull('deleted_at'),
                        ],
                    ];
                }

                $data = $request->validate($aturanKapal + [
                    'tanggal_opnam' => ['required', 'date'],
                    'lokasi' => ['required', 'in:Dock 01 — Graving Dock,Dock 02 — Floating Dock'],
                    'catatan' => ['nullable', 'string'],
                ], [
                    'new_ship.hull_number.unique' => 'Nomor lambung sudah dipakai kapal lain.',
                    'new_ship.owner_id.exists' => 'Pemilik yang dipilih tidak tersedia atau sudah dihapus.',
                    'new_ship.jenis_kapal.in' => 'Jenis kapal tidak termasuk daftar yang diizinkan.',
                ], [
                    'ship_id' => 'kapal',
                    'new_ship.name' => 'nama kapal',
                    'new_ship.hull_number' => 'nomor lambung',
                    'new_ship.owner_id' => 'pemilik kapal',
                    'new_ship.jenis_kapal' => 'jenis kapal',
                ]);

                if ($modeKapal === 'manual') {
                    $draft['ship_id'] = null;
                    $draft['new_ship'] = [
                        'name' => trim($data['new_ship']['name']),
                        'hull_number' => trim($data['new_ship']['hull_number']),
                        'owner_id' => (int) $data['new_ship']['owner_id'],
                        'jenis_kapal' => $data['new_ship']['jenis_kapal'] ?? null,
                    ];
                } else {
                    $draft['ship_id'] = (int) $data['ship_id'];
                    $draft['new_ship'] = null;
                }

                $draft['tanggal_opnam'] = $data['tanggal_opnam'];
                $draft['lokasi'] = $data['lokasi'];
                $draft['catatan'] = $data['catatan'] ?? null;
                break;

            case 2:
                $data = $request->validate([
                    'items' => ['required', 'array', 'min:1'],
                    'items.*.work_category_mode' => ['nullable', Rule::in(['master', 'manual'])],
                    'items.*.work_category_id' => ['nullable', 'integer'],
                    'items.*.work_category_manual' => ['nullable', 'string', 'max:255'],
                    'items.*.work_type_mode' => ['nullable', Rule::in(['master', 'manual'])],
                    'items.*.work_type_id' => ['nullable', 'integer'],
                    'items.*.work_type_manual' => ['nullable', 'string', 'max:255'],
                    'items.*.material_spec_mode' => ['nullable', Rule::in(['master', 'manual'])],
                    'items.*.material_spec_id' => ['nullable', 'integer'],
                    'items.*.material_spec_manual' => ['nullable', 'string', 'max:255'],
                    'items.*.unit_mode' => ['nullable', Rule::in(['master', 'manual'])],
                    'items.*.unit_id' => ['nullable', 'integer'],
                    'items.*.unit_manual' => ['nullable', 'string', 'max:255'],
                    'items.*.volume' => ['required', 'numeric', 'min:0'],
                    'items.*.ketebalan' => ['nullable', 'integer', 'min:0'],
                    'items.*.kompleksitas' => ['required', 'in:low,medium,high'],
                    'items.*.price_source' => ['sometimes', 'nullable', 'in:master,manual'],
                    'items.*.harga_manual' => ['nullable', 'numeric', 'min:0'],
                    'items.*.alasan_harga' => ['nullable', 'string'],
                    'items.*.catatan_tambahan' => ['nullable', 'string'],
                    'items.*.description' => ['required', 'string'],
                    'items.*.uid' => ['nullable', 'string', 'max:100'],
                ]);

                $items = [];
                foreach ($data['items'] as $i => $item) {
                    $pilihan = $this->pilihanItem($item, 'items.'.$i);
                    $manualData = $pilihan['manual'];
                    if ($manualData && $this->modeHarga($item) !== 'manual') {
                        throw ValidationException::withMessages([
                            'items.'.$i.'.price_source' => 'Data pekerjaan manual harus menggunakan harga satuan manual.',
                        ]);
                    }
                    $this->validasiHargaItem($item, 'items.'.$i);
                    $tariff = $manualData
                        ? null
                        : $this->cariTarif(
                            (int) $pilihan['material']['id'],
                            (int) $pilihan['unit']['id'],
                            $draft['tanggal_opnam'] ?? now()->toDateString(),
                        );

                    if (! $manualData && ! $tariff && $this->modeHarga($item) !== 'manual') {
                        $pesan = 'Tarif berlaku untuk kombinasi material dan satuan ini pada tanggal opnam tidak ditemukan. Pilih harga manual untuk item tanpa tarif.';

                        return back()->withErrors(['items' => $pesan])->withInput();
                    }

                    $unitPrice = $manualData
                        ? round((float) $item['harga_manual'], 2)
                        : $this->unitPriceItem($item, $tariff);
                    $volume = (float) $item['volume'];
                    $kompleksitas = $item['kompleksitas'] ?? null;
                    $faktorKetebalan = $this->calculator->faktorKetebalan($item['ketebalan'] ?? null);
                    $faktorKompleksitas = $this->calculator->faktorKompleksitas($kompleksitas);
                    $subtotal = $this->calculator->subtotalItem(
                        $volume,
                        $unitPrice,
                        $faktorKetebalan,
                        $faktorKompleksitas,
                    );
                    $items[] = [
                        'uid' => $item['uid'] ?? uniqid('item-'),
                        'work_category_id' => $pilihan['category']['id'],
                        'work_type_id' => $pilihan['type']['id'],
                        'material_spec_id' => $pilihan['material']['id'],
                        'unit_id' => $pilihan['unit']['id'],
                        'work_category_name' => $pilihan['category']['name'],
                        'work_type_name' => $pilihan['type']['name'],
                        'material_spec_name' => $pilihan['material']['name'],
                        'unit_name' => $pilihan['unit']['name'],
                        'work_category_mode' => $pilihan['category']['manual'] ? 'manual' : 'master',
                        'work_category_manual' => $pilihan['category']['manual'] ? $pilihan['category']['name'] : '',
                        'work_type_mode' => $pilihan['type']['manual'] ? 'manual' : 'master',
                        'work_type_manual' => $pilihan['type']['manual'] ? $pilihan['type']['name'] : '',
                        'material_spec_mode' => $pilihan['material']['manual'] ? 'manual' : 'master',
                        'material_spec_manual' => $pilihan['material']['manual'] ? $pilihan['material']['name'] : '',
                        'unit_mode' => $pilihan['unit']['manual'] ? 'manual' : 'master',
                        'unit_manual' => $pilihan['unit']['manual'] ? $pilihan['unit']['name'] : '',
                        'tariff_id' => $tariff?->id,
                        'volume' => $volume,
                        'unit_price' => $unitPrice,
                        'price_source' => $this->modeHarga($item),
                        'faktor' => round($faktorKetebalan * $faktorKompleksitas, 2),
                        'faktor_ketebalan' => $faktorKetebalan,
                        'faktor_kompleksitas' => $faktorKompleksitas,
                        'ketebalan' => $item['ketebalan'] ?? null,
                        'kompleksitas' => $kompleksitas,
                        'catatan_tambahan' => $this->catatanItem($item),
                        'subtotal' => $subtotal,
                        'adjustment' => 0,
                        'lokasi' => $item['lokasi'] ?? null,
                        'description' => $item['description'],
                        'work_type_name' => $pilihan['type']['name'],
                        'category_name' => $pilihan['category']['name'],
                        'material_name' => $pilihan['material']['name'],
                        'unit_name' => $pilihan['unit']['name'],
                    ];
                }
                $draft['items'] = $items;
                break;

            case 3:
                if (empty($draft['items'])) {
                    return redirect()->route('petugas.opnams.create', ['step' => 2]);
                }
                break;

            case 4:
                $unggahan = config('opnam.unggahan');
                $request->validate([
                    'bukti' => ['nullable', 'array'],
                    'bukti.*' => ['array'],
                    'bukti.*.*' => ['file', 'mimes:'.$unggahan['mimes'], 'max:'.$unggahan['max_kb']],
                ]);

                $validUids = collect($draft['items'] ?? [])->pluck('uid')->filter()->all();
                $uploads = $draft['uploads'] ?? [];
                foreach ($request->file('bukti', []) as $uid => $files) {
                    if (! in_array($uid, $validUids, true) || ! is_array($files)) {
                        continue;
                    }
                    foreach ($files as $file) {
                        $uploads[$uid][] = [
                            'file_path' => $file->store($unggahan['path'], $unggahan['disk']),
                            'original_name' => $file->getClientOriginalName(),
                            'mime_type' => $file->getClientMimeType(),
                            'file_size' => $file->getSize(),
                        ];
                    }
                }
                $draft['uploads'] = $uploads;
                break;

            case 5:
                return $this->saveDraft($draft, $request);
        }

        session([self::SESSION_KEY => $draft]);

        return redirect()->route('petugas.opnams.create', ['step' => min(5, $step + 1)]);
    }

    /**
     * PT-03: ubah dan hapus item pada draft tersimpan (PRD 4.6).
     * Status perlu_revisi sengaja tidak disentuh karena PT-09 masih parkir.
     */
    public function edit(Opnam $opnam): View
    {
        $this->pastikanDraftMilikSendiri($opnam);

        return view('opnams.edit', [
            'opnam' => $opnam->load('items'),
            'categories' => WorkCategory::orderBy('name')->get(),
            'workTypes' => WorkType::orderBy('name')->get(),
            'materialSpecs' => MaterialSpec::orderBy('name')->get(),
            'units' => Unit::orderBy('id')->get(),
            'tariffs' => Tariff::orderByDesc('effective_from')->get(),
            'tanggalOpnam' => $opnam->tanggal_opnam,
        ]);
    }

    public function storeItem(Request $request, Opnam $opnam): RedirectResponse
    {
        $this->pastikanDraftMilikSendiri($opnam);

        $data = $this->validasiItem($request);
        $pilihan = $this->pilihanItem($data, '');
        if ($pilihan['manual'] && $this->modeHarga($data) !== 'manual') {
            throw ValidationException::withMessages([
                'price_source' => 'Data pekerjaan manual harus menggunakan harga satuan manual.',
            ]);
        }
        $this->validasiHargaItem($data, '');

        $tariff = $pilihan['manual']
            ? null
            : $this->cariTarif((int) $pilihan['material']['id'], (int) $pilihan['unit']['id'], $opnam->tanggal_opnam);
        if (! $pilihan['manual'] && ! $tariff && $this->modeHarga($data) !== 'manual') {
            $pesan = 'Tarif berlaku untuk kombinasi material dan satuan ini pada tanggal opnam tidak ditemukan. Pilih harga manual untuk item tanpa tarif.';

            return back()->withErrors(['items' => $pesan])->withInput();
        }

        $unitPrice = $pilihan['manual']
            ? round((float) $data['harga_manual'], 2)
            : $this->unitPriceItem($data, $tariff);
        $faktorKetebalan = $this->calculator->faktorKetebalan($data['ketebalan'] ?? null);
        $faktorKompleksitas = $this->calculator->faktorKompleksitas($data['kompleksitas'] ?? null);

        DB::transaction(function () use ($opnam, $data, $pilihan, $tariff, $unitPrice, $faktorKetebalan, $faktorKompleksitas): void {
            OpnamItem::create([
                'opnam_id' => $opnam->id,
                'tariff_id' => $tariff?->id,
                'work_category_name' => $pilihan['category']['name'],
                'work_type_name' => $pilihan['type']['name'],
                'material_spec_name' => $pilihan['material']['name'],
                'unit_name' => $pilihan['unit']['name'],
                'volume' => $data['volume'],
                'unit_price' => $unitPrice,
                'price_source' => $this->modeHarga($data),
                'subtotal' => $this->calculator->subtotalItem($data['volume'], $unitPrice, $faktorKetebalan, $faktorKompleksitas),
                'faktor' => round($faktorKetebalan * $faktorKompleksitas, 2),
                'faktor_ketebalan' => $faktorKetebalan,
                'faktor_kompleksitas' => $faktorKompleksitas,
                'ketebalan' => $data['ketebalan'] ?? null,
                'kompleksitas' => $data['kompleksitas'] ?? 'low',
                'catatan_tambahan' => $this->catatanItem($data),
                'description' => $data['description'],
                'sort_order' => ((int) $opnam->items()->max('sort_order')) + 1,
            ]);
            $this->hitungUlangTotal($opnam);
        });

        return redirect()->route('petugas.opnams.edit', $opnam)->with('status', 'Item pekerjaan ditambahkan.');
    }

    public function updateItem(Request $request, Opnam $opnam, OpnamItem $item): RedirectResponse
    {
        $this->pastikanDraftMilikSendiri($opnam);
        abort_unless($item->opnam_id === $opnam->id, 404);

        $data = $this->validasiItem($request);
        $pilihan = $this->pilihanItem($data, '');
        if ($pilihan['manual'] && $this->modeHarga($data) !== 'manual') {
            throw ValidationException::withMessages([
                'price_source' => 'Data pekerjaan manual harus menggunakan harga satuan manual.',
            ]);
        }
        $this->validasiHargaItem($data, '');

        $modeHarga = $this->modeHarga($data);

        // BR-35: hanya material atau satuan yang diubah yang mencari tarif ulang.
        // Untuk item manual, tariff_id tetap diperbarui sebagai pembanding,
        // tetapi unit_price manual dipertahankan sampai Petugas mengubahnya.
        $tarifSekarang = $item->tariff;
        $gantiTarif = $pilihan['manual']
            || ! $tarifSekarang
            || (int) $pilihan['material']['id'] !== (int) $tarifSekarang->material_spec_id
            || (int) $pilihan['unit']['id'] !== (int) $tarifSekarang->unit_id;

        if ($pilihan['manual']) {
            $tariff = null;
            $tariffId = null;
            $unitPrice = round((float) $data['harga_manual'], 2);
        } elseif ($gantiTarif) {
            $tariff = $this->cariTarif((int) $pilihan['material']['id'], (int) $pilihan['unit']['id'], $opnam->tanggal_opnam);
            if (! $tariff && $modeHarga !== 'manual') {
                $pesan = 'Tarif berlaku untuk kombinasi material dan satuan ini pada tanggal opnam tidak ditemukan. Pilih harga manual untuk item tanpa tarif.';

                return back()->withErrors(['items' => $pesan])->withInput();
            }
            $tariffId = $tariff?->id;
            $unitPrice = $modeHarga === 'manual'
                ? round((float) $data['harga_manual'], 2)
                : (float) $tariff->price;
        } else {
            $tariffId = $item->tariff_id;
            $unitPrice = $modeHarga === 'manual'
                ? round((float) $data['harga_manual'], 2)
                : (float) $item->unit_price;
        }

        $faktorKetebalan = $this->calculator->faktorKetebalan($data['ketebalan'] ?? null);
        $faktorKompleksitas = $this->calculator->faktorKompleksitas($data['kompleksitas'] ?? null);

        DB::transaction(function () use ($item, $opnam, $tariffId, $pilihan, $unitPrice, $modeHarga, $data, $faktorKetebalan, $faktorKompleksitas): void {
            $item->update([
                'tariff_id' => $tariffId,
                'work_category_name' => $pilihan['category']['name'],
                'work_type_name' => $pilihan['type']['name'],
                'material_spec_name' => $pilihan['material']['name'],
                'unit_name' => $pilihan['unit']['name'],
                'unit_price' => $unitPrice,
                'price_source' => $modeHarga,
                'volume' => $data['volume'],
                'subtotal' => $this->calculator->subtotalItem($data['volume'], $unitPrice, $faktorKetebalan, $faktorKompleksitas),
                'faktor' => round($faktorKetebalan * $faktorKompleksitas, 2),
                'faktor_ketebalan' => $faktorKetebalan,
                'faktor_kompleksitas' => $faktorKompleksitas,
                'ketebalan' => $data['ketebalan'] ?? null,
                'kompleksitas' => $data['kompleksitas'] ?? 'low',
                'catatan_tambahan' => $this->catatanItem($data),
                'description' => $data['description'],
            ]);
            $this->hitungUlangTotal($opnam);
        });

        return redirect()->route('petugas.opnams.edit', $opnam)->with('status', 'Item pekerjaan diperbarui.');
    }

    public function destroyItem(Opnam $opnam, OpnamItem $item): RedirectResponse
    {
        $this->pastikanDraftMilikSendiri($opnam);
        abort_unless($item->opnam_id === $opnam->id, 404);

        foreach ($item->attachments as $attachment) {
            Storage::disk(config('opnam.unggahan.disk', 'public'))->delete($attachment->file_path);
            $attachment->delete();
        }
        $item->delete();

        $this->hitungUlangTotal($opnam);

        return redirect()->route('petugas.opnams.edit', $opnam)->with('status', 'Item pekerjaan dihapus.');
    }

    /**
     * Sumber harga: master (tarif berlaku) atau manual (input Petugas).
     * Nilai lama tanpa price_source dibaca sebagai master.
     */
    private function modeHarga(array $data): string
    {
        return ($data['price_source'] ?? 'master') === 'manual' ? 'manual' : 'master';
    }

    /**
     * Harga satuan snapshot. Mode manual memakai input Petugas; tariff_id
     * tetap disimpan dari master sebagai pembanding (tidak pernah NULL).
     */
    private function unitPriceItem(array $data, ?Tariff $tariff): float
    {
        return $this->modeHarga($data) === 'manual'
            ? round((float) $data['harga_manual'], 2)
            : (float) ($tariff?->price ?? throw ValidationException::withMessages([
                'items' => 'Tarif master tidak tersedia untuk harga sumber master.',
            ]));
    }

    /**
     * Alasan harga manual disimpan di kolom yang sudah ada, tanpa kolom baru.
     */
    private function catatanItem(array $data): ?string
    {
        if ($this->modeHarga($data) === 'manual') {
            return $data['alasan_harga'] ?? null;
        }

        return $data['catatan_tambahan'] ?? null;
    }

    /**
     * `required_if` tidak dapat menembus array bersarang (items.*), jadi
     * kewajiban harga manual dan alasan divalidasi eksplisit per item.
     */
    private function validasiHargaItem(array $data, string $prefix): void
    {
        if ($this->modeHarga($data) !== 'manual') {
            return;
        }

        $validator = Validator::make($data, [
            'harga_manual' => ['required', 'numeric', 'min:0'],
            'alasan_harga' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            $pesan = [];
            foreach ($validator->errors()->toArray() as $field => $messages) {
                $key = $prefix === '' ? $field : $prefix.'.'.$field;
                $pesan[$key] = $messages;
            }

            throw ValidationException::withMessages($pesan);
        }
    }

    private function validasiItem(Request $request): array
    {
        return $request->validate([
            'work_category_mode' => ['nullable', Rule::in(['master', 'manual'])],
            'work_category_id' => ['nullable', 'integer'],
            'work_category_manual' => ['nullable', 'string', 'max:255'],
            'work_type_mode' => ['nullable', Rule::in(['master', 'manual'])],
            'work_type_id' => ['nullable', 'integer'],
            'work_type_manual' => ['nullable', 'string', 'max:255'],
            'material_spec_mode' => ['nullable', Rule::in(['master', 'manual'])],
            'material_spec_id' => ['nullable', 'integer'],
            'material_spec_manual' => ['nullable', 'string', 'max:255'],
            'unit_mode' => ['nullable', Rule::in(['master', 'manual'])],
            'unit_id' => ['nullable', 'integer'],
            'unit_manual' => ['nullable', 'string', 'max:255'],
            'volume' => ['required', 'numeric', 'min:0'],
            'ketebalan' => ['nullable', 'integer', 'min:0'],
            'kompleksitas' => ['required', 'in:low,medium,high'],
            'price_source' => ['sometimes', 'nullable', 'in:master,manual'],
            'harga_manual' => ['nullable', 'numeric', 'min:0'],
            'alasan_harga' => ['nullable', 'string'],
            'catatan_tambahan' => ['nullable', 'string'],
            'description' => ['required', 'string'],
        ]);
    }

    /**
     * Resolves master IDs or per-transaction names. Manual names are only
     * returned to the caller; this method never creates master records.
     *
     * @return array{
     *   category: array{id: ?int, name: string, manual: bool},
     *   type: array{id: ?int, name: string, manual: bool},
     *   material: array{id: ?int, name: string, manual: bool},
     *   unit: array{id: ?int, name: string, manual: bool},
     *   manual: bool
     * }
     */
    private function pilihanItem(array $data, string $prefix): array
    {
        $category = $this->pilihanMasterAtauManual(
            $data,
            'work_category',
            WorkCategory::class,
            'work_categories',
            $prefix,
            true,
        );
        $type = $this->pilihanMasterAtauManual(
            $data,
            'work_type',
            WorkType::class,
            'work_types',
            $prefix,
        );
        $material = $this->pilihanMasterAtauManual(
            $data,
            'material_spec',
            MaterialSpec::class,
            'material_specs',
            $prefix,
        );
        $unit = $this->pilihanMasterAtauManual(
            $data,
            'unit',
            Unit::class,
            'units',
            $prefix,
        );

        if ($category['manual'] && ! $type['manual']) {
            throw ValidationException::withMessages([
                $this->fieldPath($prefix, 'work_type_mode') => 'Jenis pekerjaan harus diinput manual agar terkait dengan kategori manual.',
            ]);
        }
        if ($type['manual'] && ! $material['manual']) {
            throw ValidationException::withMessages([
                $this->fieldPath($prefix, 'material_spec_mode') => 'Material harus diinput manual agar terkait dengan jenis pekerjaan manual.',
            ]);
        }

        if (! $category['manual'] && ! $type['manual']
            && (int) WorkType::findOrFail($type['id'])->work_category_id !== $category['id']) {
            throw ValidationException::withMessages([
                $this->fieldPath($prefix, 'work_type_id') => 'Jenis pekerjaan tidak termasuk kategori yang dipilih.',
            ]);
        }

        if (! $type['manual'] && ! $material['manual']
            && (int) MaterialSpec::findOrFail($material['id'])->work_type_id !== $type['id']) {
            throw ValidationException::withMessages([
                $this->fieldPath($prefix, 'material_spec_id') => 'Material tidak termasuk jenis pekerjaan yang dipilih.',
            ]);
        }

        return [
            'category' => $category,
            'type' => $type,
            'material' => $material,
            'unit' => $unit,
            'manual' => $category['manual'] || $type['manual'] || $material['manual'] || $unit['manual'],
        ];
    }

    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelClass
     * @return array{id: ?int, name: string, manual: bool}
     */
    private function pilihanMasterAtauManual(
        array $data,
        string $key,
        string $modelClass,
        string $table,
        string $prefix,
        bool $activeCategory = false,
    ): array {
        $mode = $data[$key.'_mode'] ?? 'master';
        $hasSoftDeletes = in_array($table, ['work_categories', 'work_types', 'material_specs'], true);
        $existsRule = Rule::exists($table, 'id')->where(function ($query) use ($activeCategory, $hasSoftDeletes): void {
            if ($activeCategory) {
                $query->where('is_active', true);
            }

            if ($hasSoftDeletes) {
                $query->whereNull('deleted_at');
            }
        });

        $validated = Validator::make($data, [
            $key.'_mode' => ['nullable', Rule::in(['master', 'manual'])],
            $key.'_id' => [Rule::requiredIf($mode === 'master'), 'nullable', 'integer', $existsRule],
            $key.'_manual' => [Rule::requiredIf($mode === 'manual'), 'nullable', 'string', 'max:255'],
        ])->validate();

        if ($mode === 'manual') {
            $name = trim((string) ($validated[$key.'_manual'] ?? ''));
            if ($name === '') {
                throw ValidationException::withMessages([
                    $this->fieldPath($prefix, $key.'_manual') => 'Kolom ini wajib diisi.',
                ]);
            }

            return ['id' => null, 'name' => $name, 'manual' => true];
        }

        $record = $modelClass::findOrFail($validated[$key.'_id']);

        return ['id' => (int) $record->getKey(), 'name' => $record->name, 'manual' => false];
    }

    private function fieldPath(string $prefix, string $field): string
    {
        return $prefix === '' ? $field : $prefix.'.'.$field;
    }

    private function cariTarif(int $materialId, int $unitId, mixed $tanggalOpnam): ?Tariff
    {
        return Tariff::where('material_spec_id', $materialId)
            ->where('unit_id', $unitId)
            ->where('effective_from', '<=', $tanggalOpnam ?? now()->toDateString())
            ->orderByDesc('effective_from')
            ->first();
    }

    private function hitungUlangTotal(Opnam $opnam): void
    {
        $opnam->update([
            'total_biaya' => round(
                $this->calculator->totalBiaya($opnam->items()->get()->pluck('subtotal'))
                + (float) ($opnam->adjustment_amount ?? 0),
                2,
            ),
        ]);
    }

    private function pastikanDraftMilikSendiri(Opnam $opnam): void
    {
        abort_unless(
            $opnam->status === Opnam::STATUS_DRAFT && (int) $opnam->created_by === (int) auth()->id(),
            403,
        );
    }

    private function emptyDraft(): array
    {
        return ['ship_id' => null, 'new_ship' => null, 'tanggal_opnam' => null, 'lokasi' => null, 'catatan' => null, 'adjustment_amount' => 0, 'items' => [], 'uploads' => []];
    }

    /**
     * Data kapal untuk ditampilkan di wizard: kapal master bila dipilih,
     * atau isian manual yang belum tersimpan ke SHIPS.
     *
     * @return array<string, mixed>|null
     */
    private function shipDraft(array $draft): ?array
    {
        if (! empty($draft['ship_id'])) {
            $ship = Ship::with('owner')->find($draft['ship_id']);

            if ($ship) {
                return [
                    'id' => $ship->id,
                    'name' => $ship->name,
                    'hull_number' => $ship->hull_number,
                    'owner_id' => $ship->owner_id,
                    'owner_name' => $ship->owner?->name,
                    'jenis_kapal' => $ship->jenis_kapal,
                ];
            }
        }

        $manual = $draft['new_ship'] ?? null;

        if (! is_array($manual)) {
            return null;
        }

        return [
            'id' => null,
            'name' => $manual['name'] ?? '',
            'hull_number' => $manual['hull_number'] ?? '',
            'owner_id' => $manual['owner_id'] ?? null,
            'owner_name' => Owner::find($manual['owner_id'] ?? null)?->name,
            'jenis_kapal' => $manual['jenis_kapal'] ?? null,
        ];
    }

    private function saveDraft(array $draft, Request $request): RedirectResponse
    {
        $newShip = $draft['new_ship'] ?? null;

        if ((empty($draft['ship_id']) && empty($newShip)) || empty($draft['items'])) {
            return redirect()->route('petugas.opnams.create')
                ->with('status', 'Draft belum lengkap. Silakan ulangi dari awal.');
        }

        $opnam = DB::transaction(function () use ($draft, $newShip): Opnam {
            // Kapal yang tidak ada di master tetap mengikuti alur penyimpanan yang sudah ada.
            $ship = ! empty($draft['ship_id'])
                ? Ship::findOrFail($draft['ship_id'])
                : Ship::create([
                    'owner_id' => $newShip['owner_id'],
                    'name' => $newShip['name'],
                    'hull_number' => $newShip['hull_number'],
                    'jenis_kapal' => $newShip['jenis_kapal'] ?? null,
                ]);

            $adjustment = round((float) ($draft['adjustment_amount'] ?? 0), 2);
            $total = round($this->calculator->totalBiaya($draft['items']) + $adjustment, 2);
            $opnam = $this->numberGenerator->create([
                'ship_id' => $ship->id,
                'created_by' => auth()->id(),
                'status' => Opnam::STATUS_DRAFT,
                'tanggal_opnam' => $draft['tanggal_opnam'],
                'lokasi' => $draft['lokasi'] ?? null,
                'jenis_kapal' => $ship->jenis_kapal,
                'adjustment_amount' => $adjustment,
                'catatan' => $draft['catatan'] ?? null,
                'total_biaya' => $total,
            ]);

            $itemIds = [];
            $firstItemId = null;
            foreach ($draft['items'] as $sort => $item) {
                $created = OpnamItem::create([
                'opnam_id' => $opnam->id,
                'tariff_id' => $item['tariff_id'],
                'work_category_name' => $item['work_category_name'],
                'work_type_name' => $item['work_type_name'],
                'material_spec_name' => $item['material_spec_name'],
                'unit_name' => $item['unit_name'],
                'volume' => $item['volume'],
                'unit_price' => $item['unit_price'],
                'price_source' => $item['price_source'] ?? 'master',
                'subtotal' => $item['subtotal'],
                'faktor' => $item['faktor'] ?? 1,
                'faktor_ketebalan' => $item['faktor_ketebalan'] ?? 1,
                'faktor_kompleksitas' => $item['faktor_kompleksitas'] ?? 1,
                'ketebalan' => $item['ketebalan'] ?? null,
                'kompleksitas' => $item['kompleksitas'] ?? 'low',
                'catatan_tambahan' => $item['catatan_tambahan'] ?? null,
                'description' => $item['description'],
                'sort_order' => $sort + 1,
                'lokasi' => ($item['lokasi'] ?? null) ?: ($draft['lokasi'] ?? null),
                ]);
                if (! empty($item['uid'])) {
                    $itemIds[$item['uid']] = $created->id;
                }
                $firstItemId ??= $created->id;
            }

            foreach ($draft['uploads'] ?? [] as $uid => $files) {
                $itemId = $itemIds[$uid] ?? $firstItemId;
                foreach ($files as $upload) {
                    OpnamAttachment::create([
                        'opnam_item_id' => $itemId,
                        'uploaded_by' => auth()->id(),
                        'file_path' => $upload['file_path'],
                        'original_name' => $upload['original_name'],
                        'mime_type' => $upload['mime_type'],
                        'file_size' => $upload['file_size'],
                        'keterangan' => null,
                    ]);
                }
            }
            return $opnam;
        });

        session()->forget(self::SESSION_KEY);

        if ($request->input('aksi') === 'kirim') {
            $this->ajukan($opnam);

            return redirect()->route('petugas.opnams.index')
                ->with('status', "Opnam {$opnam->opnam_number} berhasil dikirim untuk review.");
        }

        return redirect()->route('petugas.opnams.create')
            ->with('status', "Draft {$opnam->opnam_number} berhasil disimpan.");
    }

    /**
     * ST-01: draft → menunggu_review. Dipakai wizard dan draft tersimpan.
     * Snapshot biaya tidak dihitung ulang; hanya status, submitted_at, dan
     * riwayat status yang berubah (PRD 3.3, taskinstruction 3.4).
     */
    private function ajukan(Opnam $opnam): void
    {
        $from = $opnam->status;

        DB::transaction(function () use ($opnam, $from) {
            $opnam->update([
                'status' => Opnam::STATUS_MENUNGGU_REVIEW,
                'submitted_at' => now(),
            ]);

            $opnam->statusHistories()->create([
                'from_status' => $from,
                'to_status' => Opnam::STATUS_MENUNGGU_REVIEW,
                'changed_by' => auth()->id(),
            ]);
        });
    }
}
