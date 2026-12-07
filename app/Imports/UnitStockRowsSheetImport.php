<?php

declare(strict_types=1);

namespace App\Imports;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Row;
use RuntimeException;

final class UnitStockRowsSheetImport implements OnEachRow, WithChunkReading
{
    private const array HEADINGS = [
        'kode_barang',
        'nama_barang',
        'kategori',
        'satuan',
        'qty',
        'harga_satuan',
        'minimum_stok',
        'lokasi',
        'catatan',
    ];

    private const array REQUIRED_HEADINGS = ['kode_barang', 'nama_barang', 'kategori', 'satuan', 'qty'];

    private const array ALIASES = [
        'kode' => 'kode_barang',
        'kode_barang' => 'kode_barang',
        'code' => 'kode_barang',
        'nama' => 'nama_barang',
        'nama_barang' => 'nama_barang',
        'name' => 'nama_barang',
        'barang' => 'nama_barang',
        'kategori' => 'kategori',
        'category' => 'kategori',
        'satuan' => 'satuan',
        'unit' => 'satuan',
        'uom' => 'satuan',
        'qty' => 'qty',
        'qty_fisik' => 'qty',
        'jumlah' => 'qty',
        'stok' => 'qty',
        'harga_satuan' => 'harga_satuan',
        'harga' => 'harga_satuan',
        'hpp' => 'harga_satuan',
        'hpp_awal' => 'harga_satuan',
        'harga_item' => 'harga_satuan',
        'harga_per_item' => 'harga_satuan',
        'minimum_stok' => 'minimum_stok',
        'stok_minimum' => 'minimum_stok',
        'min_stok' => 'minimum_stok',
        'minimum' => 'minimum_stok',
        'lokasi' => 'lokasi',
        'rak' => 'lokasi',
        'lokasi_rak' => 'lokasi',
        'catatan' => 'catatan',
        'keterangan' => 'catatan',
        'note' => 'catatan',
    ];

    /** @var array<string, int> */
    private array $columnIndexes = [];

    private int $rowCount = 0;

    private ?int $headerRowIndex = null;

    /** @param resource $stream */
    public function __construct(private readonly mixed $stream)
    {
        if (! is_resource($stream)) {
            throw new RuntimeException('Penyimpanan sementara untuk membaca file Excel tidak tersedia.');
        }
    }

    public function onRow(Row $row): void
    {
        $cells = $row->toArray();

        if ($this->headerRowIndex === null) {
            $headerIndexes = $this->headerIndexes($cells);
            $missingHeadings = array_diff(self::REQUIRED_HEADINGS, array_keys($headerIndexes));
            $rowIndex = $row->getIndex();

            if ($rowIndex === 1 && $headerIndexes === []) {
                return;
            }

            if ($missingHeadings !== []) {
                throw ValidationException::withMessages([
                    'file' => 'Header kolom wajib tidak lengkap: '.implode(', ', $missingHeadings).'. Gunakan template import stok awal Unit Bisnis.',
                ]);
            }

            $this->headerRowIndex = $rowIndex;
            $this->columnIndexes = $headerIndexes;

            return;
        }

        $record = [];
        $hasValue = false;

        foreach (self::HEADINGS as $heading) {
            $colIndex = $this->columnIndexes[$heading] ?? null;
            $raw = $colIndex !== null ? ($cells[$colIndex] ?? '') : '';
            $value = Str::squish((string) $raw);
            $record[$heading] = $value;
            if ($value !== '') {
                $hasValue = true;
            }
        }

        if (! $hasValue) {
            return;
        }

        $this->rowCount++;
        $record['row'] = (string) $this->rowCount;

        if ($this->rowCount > 50000) {
            throw ValidationException::withMessages([
                'file' => 'Maksimal 50.000 baris data per file import.',
            ]);
        }

        fwrite($this->stream, json_encode($record, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function rowCount(): int
    {
        return $this->rowCount;
    }

    /**
     * @param  array<int|string, mixed>  $cells
     * @return array<string, int>
     */
    private function headerIndexes(array $cells): array
    {
        $indexes = [];
        foreach ($cells as $colIndex => $cellValue) {
            $normalized = preg_replace('/[\s\/-]+/', '_', mb_strtolower(trim((string) $cellValue))) ?? '';
            $mapped = self::ALIASES[$normalized] ?? null;
            if ($mapped !== null && ! isset($indexes[$mapped])) {
                $indexes[$mapped] = (int) $colIndex;
            }
        }

        return $indexes;
    }
}
