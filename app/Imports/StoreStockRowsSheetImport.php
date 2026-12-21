<?php

declare(strict_types=1);

namespace App\Imports;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Row;
use RuntimeException;

final class StoreStockRowsSheetImport implements OnEachRow, WithChunkReading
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

    private array $columnIndexes = [];

    private int $rowCount = 0;

    private ?int $headerRowIndex = null;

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
                    'file' => 'Header sheet Stok Awal Store harus memiliki kolom wajib: '.implode(', ', $missingHeadings).'.',
                ]);
            }

            $this->columnIndexes = $headerIndexes;
            $this->headerRowIndex = $rowIndex;

            return;
        }

        $values = [];

        foreach (self::HEADINGS as $heading) {
            $value = $cells[$this->columnIndexes[$heading] ?? -1] ?? '';
            $values[$heading] = is_scalar($value) ? trim((string) $value) : '';
        }

        if (count(array_filter($values, static fn (string $value): bool => $value !== '')) === 0) {
            return;
        }

        $record = [
            'row' => $row->getIndex(),
            'kode_barang' => $values['kode_barang'],
            'nama_barang' => $values['nama_barang'],
            'kategori' => $values['kategori'],
            'satuan' => $values['satuan'],
            'qty' => $values['qty'],
            'harga_satuan' => $values['harga_satuan'],
            'minimum_stok' => $values['minimum_stok'],
            'lokasi' => $values['lokasi'],
            'catatan' => $values['catatan'],
        ];

        $line = json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL;
        $written = fwrite($this->stream, $line);

        if ($written !== strlen($line)) {
            throw new RuntimeException('Data dari file Excel tidak dapat disiapkan untuk ditinjau.');
        }

        $this->rowCount++;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function rowCount(): int
    {
        return $this->rowCount;
    }

    private function headerIndexes(array $cells): array
    {
        $indexes = [];

        foreach (array_values($cells) as $index => $cell) {
            if (! is_scalar($cell)) {
                continue;
            }

            $normalized = Str::of((string) $cell)
                ->lower()
                ->squish()
                ->replace([' ', '-', '.'], '_')
                ->value();

            $canonical = self::ALIASES[$normalized] ?? null;

            if ($canonical !== null && ! isset($indexes[$canonical])) {
                $indexes[$canonical] = $index;
            }
        }

        return $indexes;
    }
}
