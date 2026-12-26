<?php

declare(strict_types=1);

namespace App\Http\Controllers\UnitBisnis\AdminGudangUmum;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Shared\MenuService;
use App\Support\Authorization\PermissionAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class MenuPageController extends Controller
{
    private const array PAGE_CONTENT = [
        'unit.admin.persetujuan' => [
            'description' => 'Ruang kerja untuk merangkum persetujuan dokumen stok opname, koreksi, dan pengembalian.',
            'scope' => 'Status permintaan, unit, pemohon, dampak stok, dan keputusan pemeriksa.',
            'note' => 'Alur persetujuan gabungan belum disatukan. Proses yang sudah tersedia tetap berjalan pada halaman transaksi masing-masing.',
        ],
        'admin.print-export-settings' => [
            'description' => 'Pengelolaan profil format cetak dan ekspor untuk laporan Gudang Umum.',
            'scope' => 'Format PDF/Excel, identitas dokumen, kolom, orientasi, dan versi profil.',
            'note' => 'Menu sudah aktif. Pengaturan format belum diterapkan ke generator laporan.',
        ],
        'unit.admin.rekap.pengeluaran' => [
            'description' => 'Rekap jumlah dan nilai pengeluaran barang per tanggal dengan rincian sumber transaksi.',
            'scope' => 'Barang, tanggal, kategori, area/pemakai, dokumen, qty, HPP, dan nilai pengeluaran.',
            'note' => 'Agregasi khusus ini belum tersedia. Halaman tidak menampilkan angka sampai sumber dan rumus laporan diterapkan.',
        ],
        'unit.admin.rekap.supplier' => [
            'description' => 'Perbandingan nilai transaksi tercatat dengan nilai pembanding per supplier atau mitra.',
            'scope' => 'Entitas, periode, nilai tercatat, nilai pembanding, selisih, bukti, dan catatan review.',
            'note' => 'Formula serta arti nilai pembanding workbook belum disahkan; angka tidak ditampilkan sebelum definisinya jelas.',
        ],
        'unit.admin.rekap.kontrol-total' => [
            'description' => 'Kontrol nilai total persediaan sistem terhadap saldo pembanding yang dicatat terpisah.',
            'scope' => 'Periode, total qty/nilai sistem, saldo pembanding, selisih, dan status tindak lanjut.',
            'note' => 'Sumber saldo pembanding dan proses rekonsiliasinya belum tersedia di aplikasi.',
        ],
        'unit.admin.rekap.kontrol-fisik' => [
            'description' => 'Monitoring kelengkapan sesi hitung fisik dan tindak lanjut selisih persediaan.',
            'scope' => 'Sesi opname, barang belum dihitung, selisih, reviewer, dan status tindak lanjut.',
            'note' => 'Menu ini terpisah dari daftar hasil opname yang sudah tersedia; kontrol sesi belum disajikan di sini.',
        ],
        'unit.admin.rekap.persediaan' => [
            'description' => 'Rekap pergerakan qty, nilai persediaan, dan HPP harian per barang dalam satu rentang tanggal.',
            'scope' => 'Saldo awal, penerimaan, pengeluaran, saldo akhir, HPP, nilai, dan versi kalkulasi.',
            'note' => 'Halaman rekap harian belum menampilkan agregasi lintas tanggal.',
        ],
        'unit.admin.rekap.kwh' => [
            'description' => 'Rekap pembacaan meter LWBP/WBP, pemakaian, tarif, dan komponen tagihan listrik.',
            'scope' => 'Periode, meter, angka bacaan, selisih KWH, tarif, pajak, dan total biaya.',
            'note' => 'Data utilitas KWH belum tersedia sebagai transaksi di aplikasi Gudang Umum.',
        ],
        'unit.admin.rekap.export' => [
            'description' => 'Pusat pemilihan laporan, parameter, format, dan riwayat berkas hasil ekspor.',
            'scope' => 'Jenis laporan, periode, filter, format keluaran, pembuat, dan waktu ekspor.',
            'note' => 'Ekspor laporan yang ada masih tersedia dari masing-masing halaman; pusat ekspor belum menggabungkannya.',
        ],
    ];

    public function __invoke(Request $request, MenuService $menuService): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $menuKey = $request->query('menu');
        abort_unless(is_string($menuKey) && isset(self::PAGE_CONTENT[$menuKey]), 404);

        $menu = collect($menuService->definitions())
            ->firstWhere('key', $menuKey);
        abort_unless(is_array($menu), 404);
        abort_unless(PermissionAccess::allows($user, $menu['permissions']), 403);

        return view('unit-bisnis.admin-gudang-umum.reports.menu-page', [
            'menu' => $menu,
            'content' => self::PAGE_CONTENT[$menuKey],
        ]);
    }
}
