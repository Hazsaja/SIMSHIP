<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Billing;
use App\Models\BillingAdjustment;
use App\Models\MaterialSpec;
use App\Models\Opnam;
use App\Models\OpnamItem;
use App\Models\Tariff;
use App\Models\Unit;
use App\Models\WorkCategory;
use App\Models\WorkType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * AD-07 dan DR-03: revisi data opnam oleh Admin dan Direksi.
 *
 * Service ini memakai OpnamCostCalculator yang sama dengan form pencatatan,
 * sehingga subtotal dan total tidak berbeda antar jalur (BR-32, BR-35).
 */
final class RevisiOpnamService
{
    public function __construct(private readonly OpnamCostCalculator $calculator) {}

    /**
     * @return array<string, list<string>>
     */
    public function aturanOpnam(): array
    {
        return [
            'tanggal_opnam' => ['required', 'date'],
            'catatan' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public function aturanItem(): array
    {
        return [
            'work_category_mode' => ['nullable', 'in:master,manual'],
            'work_category_id' => ['nullable', 'integer'],
            'work_category_manual' => ['nullable', 'string', 'max:255'],
            'work_type_mode' => ['nullable', 'in:master,manual'],
            'work_type_id' => ['nullable', 'integer'],
            'work_type_manual' => ['nullable', 'string', 'max:255'],
            'material_spec_mode' => ['nullable', 'in:master,manual'],
            'material_spec_id' => ['nullable', 'integer'],
            'material_spec_manual' => ['nullable', 'string', 'max:255'],
            'unit_mode' => ['nullable', 'in:master,manual'],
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
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function kombinasiValid(array $data): bool
    {
        $workType = WorkType::find($data['work_type_id']);
        $material = MaterialSpec::find($data['material_spec_id']);

        return $workType && $material
            && (int) $workType->work_category_id === (int) $data['work_category_id']
            && (int) $material->work_type_id === (int) $data['work_type_id'];
    }

    /**
     * Resolve transaction values without creating or updating master rows.
     *
     * @return array{category: array{id: ?int, name: string, manual: bool}, type: array{id: ?int, name: string, manual: bool}, material: array{id: ?int, name: string, manual: bool}, unit: array{id: ?int, name: string, manual: bool}, manual: bool}
     */
    private function pilihanItem(array $data): array
    {
        $pilihan = [];
        foreach ([
            'work_category' => [WorkCategory::class, 'work_categories', true],
            'work_type' => [WorkType::class, 'work_types', false],
            'material_spec' => [MaterialSpec::class, 'material_specs', false],
            'unit' => [Unit::class, 'units', false],
        ] as $key => [$model, $table, $activeCategory]) {
            $mode = $data[$key.'_mode'] ?? 'master';
            $hasSoftDeletes = in_array($table, ['work_categories', 'work_types', 'material_specs'], true);
            $exists = Rule::exists($table, 'id')->where(function ($query) use ($hasSoftDeletes, $activeCategory): void {
                if ($hasSoftDeletes) {
                    $query->whereNull('deleted_at');
                }
                if ($activeCategory) {
                    $query->where('is_active', true);
                }
            });
            $rules = [
                $key.'_mode' => ['nullable', 'in:master,manual'],
                $key.'_id' => [$mode === 'master' ? 'required' : 'nullable', 'integer', $exists],
                $key.'_manual' => [$mode === 'manual' ? 'required' : 'nullable', 'string', 'max:255'],
            ];
            $validated = Validator::make($data, $rules)->validate();

            if ($mode === 'manual') {
                $name = trim((string) ($validated[$key.'_manual'] ?? ''));
                if ($name === '') {
                    throw ValidationException::withMessages([$key.'_manual' => 'Kolom ini wajib diisi.']);
                }
                $pilihan[$this->pilihanKey($key)] = ['id' => null, 'name' => $name, 'manual' => true];
            } else {
                $record = $model::findOrFail($validated[$key.'_id']);
                $pilihan[$this->pilihanKey($key)] = ['id' => (int) $record->getKey(), 'name' => $record->name, 'manual' => false];
            }
        }

        $category = $pilihan['category'];
        $type = $pilihan['type'];
        $material = $pilihan['material'];
        if ($category['manual'] && ! $type['manual']) {
            throw ValidationException::withMessages([
                'work_type_mode' => 'Jenis pekerjaan harus diinput manual agar terkait dengan kategori manual.',
            ]);
        }
        if ($type['manual'] && ! $material['manual']) {
            throw ValidationException::withMessages([
                'material_spec_mode' => 'Material harus diinput manual agar terkait dengan jenis pekerjaan manual.',
            ]);
        }
        if (! $category['manual'] && ! $type['manual']
            && (int) WorkType::findOrFail($type['id'])->work_category_id !== $category['id']) {
            throw ValidationException::withMessages(['work_type_id' => 'Jenis pekerjaan tidak termasuk kategori yang dipilih.']);
        }
        if (! $type['manual'] && ! $material['manual']
            && (int) MaterialSpec::findOrFail($material['id'])->work_type_id !== $type['id']) {
            throw ValidationException::withMessages(['material_spec_id' => 'Material tidak termasuk jenis pekerjaan yang dipilih.']);
        }

        $pilihan['manual'] = collect([$category, $type, $material, $pilihan['unit']])->contains(fn ($value) => $value['manual']);

        return $pilihan;
    }

    private function pilihanKey(string $field): string
    {
        return match ($field) {
            'work_category' => 'category',
            'work_type' => 'type',
            'material_spec' => 'material',
            default => 'unit',
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function tarifUntuk(Opnam $opnam, array $data): ?Tariff
    {
        return Tariff::where('material_spec_id', $data['material_spec_id'])
            ->where('unit_id', $data['unit_id'])
            ->where('effective_from', '<=', $opnam->tanggal_opnam ?? now()->toDateString())
            ->orderByDesc('effective_from')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function dataForm(Opnam $opnam, string $mode, array $urls): array
    {
        return [
            'opnam' => $opnam->load([
                'ship',
                'items.tariff.unit',
                'items.tariff.materialSpec' => fn ($query) => $query->withTrashed(),
            ]),
            'mode' => $mode,
            'urls' => $urls,
            'categories' => WorkCategory::orderBy('name')->get(),
            'workTypes' => WorkType::orderBy('name')->get(),
            'materialSpecs' => MaterialSpec::orderBy('name')->get(),
            'units' => Unit::orderBy('id')->get(),
            'tariffs' => Tariff::orderByDesc('effective_from')->get(),
            'tanggalOpnam' => $opnam->tanggal_opnam,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function perbaruiOpnam(Opnam $opnam, array $data, string $event, Request $request): void
    {
        $old = $this->opnamSnapshot($opnam);

        DB::transaction(function () use ($opnam, $data, $event, $request, $old) {
            $opnam->update([
                'tanggal_opnam' => $data['tanggal_opnam'],
                'catatan' => $data['catatan'] ?? null,
            ]);

            $this->hitungUlang($opnam);
            $this->catat($opnam, $event, 'data opnam diperbarui', $old, $this->opnamSnapshot($opnam), $request);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function tambahItem(Opnam $opnam, array $data, string $event, Request $request): void
    {
        $pilihan = $this->pilihanItem($data);
        $priceSource = $this->modeHarga($data);
        $tariff = $pilihan['manual'] ? null : $this->tarifUntuk($opnam, [
            'material_spec_id' => $pilihan['material']['id'],
            'unit_id' => $pilihan['unit']['id'],
        ]);
        $unitPrice = $this->hargaItem($data, $priceSource, $tariff);
        $payload = $this->payloadItem($data, $pilihan, $tariff, $priceSource, $unitPrice);

        DB::transaction(function () use ($opnam, $payload, $event, $request) {
            $item = OpnamItem::create($payload + [
                'opnam_id' => $opnam->getKey(),
                'lokasi' => $opnam->lokasi,
                'sort_order' => ((int) $opnam->items()->max('sort_order')) + 1,
            ]);

            $this->hitungUlang($opnam);
            $this->catat($opnam, $event, 'item pekerjaan ditambahkan', ['item' => null], ['item' => $this->itemSnapshot($item)], $request);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function perbaruiItem(Opnam $opnam, OpnamItem $item, array $data, string $event, Request $request): void
    {
        abort_unless($item->opnam_id === $opnam->getKey(), 404);

        $pilihan = $this->pilihanItem($data);
        $priceSource = $this->modeHarga($data);
        $tarifSekarang = $item->tariff;
        $gantiTarif = ! $tarifSekarang
            || (int) $pilihan['material']['id'] !== (int) $tarifSekarang->material_spec_id
            || (int) $pilihan['unit']['id'] !== (int) $tarifSekarang->unit_id;
        if ($pilihan['manual']) {
            $tariff = null;
        } elseif ($gantiTarif) {
            $tariff = $this->tarifUntuk($opnam, [
                'material_spec_id' => $pilihan['material']['id'],
                'unit_id' => $pilihan['unit']['id'],
            ]);
        } else {
            $tariff = $tarifSekarang;
        }
        $unitPrice = $this->hargaItem($data, $priceSource, $tariff);
        $payload = $this->payloadItem($data, $pilihan, $tariff, $priceSource, $unitPrice);

        $old = $this->itemSnapshot($item);

        DB::transaction(function () use ($opnam, $item, $payload, $event, $request, $old) {
            $item->update($payload);
            $this->hitungUlang($opnam);
            $this->catat($opnam, $event, 'item pekerjaan diperbarui', ['item' => $old], ['item' => $this->itemSnapshot($item)], $request);
        });
    }

    public function hapusItem(Opnam $opnam, OpnamItem $item, string $event, Request $request): void
    {
        abort_unless($item->opnam_id === $opnam->getKey(), 404);

        $old = $this->itemSnapshot($item);

        DB::transaction(function () use ($opnam, $item, $event, $request, $old) {
            foreach ($item->attachments as $attachment) {
                Storage::disk(config('opnam.unggahan.disk', 'public'))->delete($attachment->file_path);
                $attachment->delete();
            }
            $item->delete();

            $this->hitungUlang($opnam);
            $this->catat($opnam, $event, 'item pekerjaan dihapus', ['item' => $old], ['item' => null], $request);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payloadItem(array $data, array $pilihan, ?Tariff $tariff, string $priceSource, float $unitPrice): array
    {
        $faktorKetebalan = $this->calculator->faktorKetebalan($data['ketebalan'] ?? null);
        $faktorKompleksitas = $this->calculator->faktorKompleksitas($data['kompleksitas'] ?? null);

        return [
            'tariff_id' => $tariff?->getKey(),
            'work_category_name' => $pilihan['category']['name'],
            'work_type_name' => $pilihan['type']['name'],
            'material_spec_name' => $pilihan['material']['name'],
            'unit_name' => $pilihan['unit']['name'],
            'volume' => $data['volume'],
            'unit_price' => $unitPrice,
            'price_source' => $priceSource,
            'subtotal' => $this->calculator->subtotalItem($data['volume'], $unitPrice, $faktorKetebalan, $faktorKompleksitas),
            'faktor' => round($faktorKetebalan * $faktorKompleksitas, 2),
            'faktor_ketebalan' => $faktorKetebalan,
            'faktor_kompleksitas' => $faktorKompleksitas,
            'ketebalan' => $data['ketebalan'] ?? null,
            'kompleksitas' => $data['kompleksitas'] ?? 'low',
            'catatan_tambahan' => $priceSource === 'manual'
                ? ($data['alasan_harga'] ?? null)
                : ($data['catatan_tambahan'] ?? null),
            'description' => $data['description'],
        ];
    }

    private function modeHarga(array $data): string
    {
        return ($data['price_source'] ?? 'master') === 'manual' ? 'manual' : 'master';
    }

    private function hargaItem(array $data, string $source, ?Tariff $tariff): float
    {
        if ($source === 'manual') {
            $validated = Validator::make($data, [
                'harga_manual' => ['required', 'numeric', 'min:0'],
                'alasan_harga' => ['required', 'string'],
            ])->validate();

            if (trim((string) $validated['alasan_harga']) === '') {
                throw ValidationException::withMessages(['alasan_harga' => 'Alasan harga manual wajib diisi.']);
            }

            return round((float) $validated['harga_manual'], 2);
        }

        if (! $tariff) {
            throw ValidationException::withMessages(['items' => 'Tarif berlaku tidak ditemukan. Pilih harga manual untuk item tanpa tarif.']);
        }

        return (float) $tariff->price;
    }

    /**
     * Total opnam dihitung ulang dari item yang tersimpan dan penyesuaian yang
     * sudah ada. Tagihan menunggu approval ikut diselaraskan, dengan tanda
     * diskon/markup tetap dipertahankan (BR-19, BR-20, BR-32).
     */
    private function hitungUlang(Opnam $opnam): void
    {
        $total = round(
            $this->calculator->totalBiaya($opnam->items()->get()->pluck('subtotal'))
            + (float) ($opnam->adjustment_amount ?? 0),
            2,
        );

        $opnam->update(['total_biaya' => $total]);

        $billing = Billing::where('opnam_id', $opnam->getKey())->first();
        if (! $billing || $billing->status !== Billing::STATUS_MENUNGGU_APPROVAL) {
            return;
        }

        $penyesuaian = (float) $billing->adjustment_amount;
        $jenis = $billing->adjustments->first()?->adjustment_type;
        $totalTagihan = $jenis === BillingAdjustment::TYPE_DISKON
            ? $total - $penyesuaian
            : $total + $penyesuaian;

        $billing->update([
            'subtotal_amount' => $total,
            'total_amount' => round($totalTagihan, 2),
        ]);
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function catat(Opnam $opnam, string $event, string $keterangan, array $old, array $new, Request $request): void
    {
        ActivityLog::create([
            'user_id' => auth()->id(),
            'event' => $event,
            'subject_type' => $opnam->getMorphClass(),
            'subject_id' => $opnam->getKey(),
            'description' => "Opnam {$opnam->opnam_number}: {$keterangan}.",
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function opnamSnapshot(Opnam $opnam): array
    {
        return [
            'tanggal_opnam' => $opnam->tanggal_opnam?->toDateString(),
            'catatan' => $opnam->catatan,
            'total_biaya' => (float) $opnam->total_biaya,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function itemSnapshot(OpnamItem $item): array
    {
        return [
            'id' => $item->getKey(),
            'description' => $item->description,
            'tariff_id' => $item->tariff_id,
            'work_category_name' => $item->work_category_name,
            'work_type_name' => $item->work_type_name,
            'material_spec_name' => $item->material_spec_name,
            'unit_name' => $item->unit_name,
            'price_source' => $item->price_source ?? 'master',
            'volume' => (float) $item->volume,
            'unit_price' => (float) $item->unit_price,
            'faktor' => (float) $item->faktor,
            'ketebalan' => $item->ketebalan,
            'kompleksitas' => $item->kompleksitas,
            'catatan_tambahan' => $item->catatan_tambahan,
            'subtotal' => (float) $item->subtotal,
        ];
    }
}
