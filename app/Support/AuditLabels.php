<?php

namespace App\Support;

/**
 * Menerjemahkan kode aksi audit menjadi kalimat yang bisa dibaca manusia.
 *
 * Kode aksi (`rental.catalog.product.toggle`) enak dicari dengan grep dan stabil
 * untuk mesin, tetapi buruk dibaca mata: admin yang sedang menjawab "siapa yang
 * menonaktifkan papan ini" tidak perlu menebak arti `toggle`. Karena itu kode
 * aslinya tetap ditampilkan, hanya saja sebagai keterangan kecil di samping
 * kalimat Indonesianya — bukan sebagai satu-satunya judul.
 *
 * Pemetaan sengaja dibuat longgar: aksi baru yang belum terdaftar tetap tampil
 * sebagai kalimat yang wajar (kata kerja + nama objek hasil pemisahan titik),
 * tidak pernah sebagai kode mentah.
 */
final class AuditLabels
{
    /** Kunci modul untuk penyaring: dua ruas pertama `rental.*`, selain itu ruas pertama. */
    private const MODUL = [
        'rental.catalog' => 'Katalog papan',
        'rental.voucher' => 'Voucher sewa',
        'rental.university' => 'Universitas & tarif',
        'rental.addon' => 'Item tambahan',
        'rental.payment_settings' => 'Rekening pembayaran',
        'cashbook' => 'Buku kas',
    ];

    /** Objek tindakan: awalan aksi tanpa ruas kata kerja terakhir. */
    private const OBJEK = [
        'rental.catalog.category' => 'kategori katalog',
        'rental.catalog.product' => 'papan katalog',
        'rental.catalog.variant' => 'warna papan',
        'rental.catalog.package' => 'paket durasi',
        'rental.voucher' => 'voucher sewa',
        'rental.university' => 'universitas',
        'rental.addon' => 'item tambahan',
        'rental.payment_settings' => 'rekening pembayaran',
        'cashbook.manual' => 'entri buku kas',
    ];

    private const KATA_KERJA = [
        'create' => 'Membuat',
        'store' => 'Menambahkan',
        'update' => 'Mengubah',
        'delete' => 'Menghapus',
        'destroy' => 'Menghapus',
        'toggle' => 'Mengubah status',
        'restore' => 'Memulihkan',
    ];

    /** Warna titik penanda per modul; hanya hiasan, teksnya tetap lengkap. */
    private const NADA = [
        'rental.catalog' => 'info',
        'rental.voucher' => 'warn',
        'rental.university' => 'info',
        'rental.addon' => 'mute',
        'rental.payment_settings' => 'warn',
        'cashbook' => 'ok',
    ];

    private const LABEL_KOLOM = [
        'amount' => 'Jumlah',
        'base_price' => 'Harga dasar',
        'price' => 'Harga paket',
        'price_unit' => 'Perhitungan',
        'stock' => 'Stok',
        'is_active' => 'Status',
        'name' => 'Nama',
        'code' => 'Kode',
        'type' => 'Jenis potongan',
        'value' => 'Nilai potongan',
        'min_order' => 'Minimum belanja',
        'max_discount' => 'Batas potongan',
        'quota' => 'Kuota',
        'starts_at' => 'Mulai berlaku',
        'ends_at' => 'Berakhir',
        'entry_date' => 'Tanggal entri',
        'entry_type' => 'Jenis entri',
        'category' => 'Kategori',
        'notes' => 'Catatan',
        'summary' => 'Ringkasan',
        'days' => 'Durasi (hari)',
        'delivery_fee' => 'Ongkos antar',
        'collection_fee' => 'Ongkos jemput',
        'size' => 'Ukuran',
        'description' => 'Deskripsi',
        'color' => 'Warna',
        'sort_order' => 'Urutan',
        'image_path' => 'Foto',
        'rental_category_id' => 'Kategori',
        'bank_name' => 'Nama bank',
        'bank_account' => 'Nomor rekening',
        'bank_holder' => 'Atas nama',
        'is_percent' => 'Bentuk potongan',
        'not_rental_payment' => 'Bukan pembayaran sewa',
    ];

    private const KOLOM_UANG = [
        'amount', 'base_price', 'price', 'delivery_fee', 'collection_fee',
        'min_order', 'max_discount', 'total', 'subtotal', 'discount',
    ];

    private const KOLOM_TANGGAL = ['entry_date', 'starts_at', 'ends_at', 'starts_on', 'ends_on'];

    /** Kunci modul yang dipakai penyaring `action` (mis. `rental.catalog`). */
    public static function modul(string $aksi): string
    {
        $bagian = explode('.', $aksi);

        if (($bagian[0] ?? '') === 'rental' && isset($bagian[1]) && $bagian[1] !== '') {
            return 'rental.'.$bagian[1];
        }

        return $bagian[0] !== '' ? $bagian[0] : 'lainnya';
    }

    /** Nama modul untuk dibaca: "Katalog papan", "Buku kas", … */
    public static function labelModul(string $kunci): string
    {
        if (isset(self::MODUL[$kunci])) {
            return self::MODUL[$kunci];
        }

        return self::manusiawi(str_replace(['rental.', '.', '_'], ['', ' ', ' '], $kunci));
    }

    /** Kalimat tindakan: "Membuat kategori katalog", "Mengubah status voucher sewa". */
    public static function label(string $aksi): string
    {
        $bagian = explode('.', $aksi);
        $kerja = array_pop($bagian) ?? '';

        $kataKerja = self::KATA_KERJA[$kerja] ?? self::manusiawi(str_replace('_', ' ', $kerja));
        $awalan = implode('.', $bagian);

        $objek = self::OBJEK[$awalan]
            ?? self::manusiawi(str_replace(['rental.', '.', '_'], ['', ' ', ' '], $awalan));

        return trim($kataKerja.' '.$objek) ?: $aksi;
    }

    /** Nada titik penanda: `info`, `warn`, `ok`, atau `mute`. */
    public static function nada(string $aksi): string
    {
        return self::NADA[self::modul($aksi)] ?? 'mute';
    }

    /** Nama kolom yang dibaca manusia. */
    public static function labelKolom(string $kolom): string
    {
        if (isset(self::LABEL_KOLOM[$kolom])) {
            return self::LABEL_KOLOM[$kolom];
        }

        $dasar = (string) preg_replace('/_(id|at)$/', '', $kolom);

        return self::LABEL_KOLOM[$dasar] ?? self::manusiawi(str_replace('_', ' ', $dasar));
    }

    /** Nilai snapshot untuk dibaca: uang, tanggal, status, atau teks. */
    public static function nilai(string $kolom, mixed $nilai): string
    {
        if (is_bool($nilai)) {
            if ($kolom === 'is_active') {
                return $nilai ? 'Aktif' : 'Nonaktif';
            }

            return $nilai ? 'Ya' : 'Tidak';
        }

        if ($nilai === null) {
            return '(kosong)';
        }

        if (is_array($nilai)) {
            return (string) json_encode($nilai, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        if (in_array($kolom, self::KOLOM_UANG, true) && is_numeric($nilai)) {
            return 'Rp '.number_format((float) $nilai, 0, ',', '.');
        }

        if (in_array($kolom, self::KOLOM_TANGGAL, true) && is_string($nilai) && $nilai !== '') {
            $waktu = strtotime($nilai);

            return $waktu !== false ? date('d/m/Y', $waktu) : $nilai;
        }

        return (string) $nilai;
    }

    /**
     * Sasaran tindakan: nama yang dibaca manusia + tautan ke halamannya.
     *
     * @return array{label: string, url: string|null}|null
     */
    public static function target(?string $tipe, mixed $id): ?array
    {
        if ($tipe === null) {
            return null;
        }

        $peta = [
            'App\Models\RentalProduct' => ['Papan katalog', 'admin.catalog.index', '#papan-'],
            'App\Models\RentalCategory' => ['Kategori katalog', 'admin.catalog.index', null],
            'App\Models\RentalProductVariant' => ['Warna papan', 'admin.catalog.index', null],
            'App\Models\RentalDurationPackage' => ['Paket durasi', 'admin.catalog.index', null],
            'App\Models\Voucher' => ['Voucher sewa', 'admin.rental.vouchers.index', null],
            'App\Models\RentalUniversity' => ['Universitas', 'admin.rental.universities.index', null],
            'App\Models\RentalAddon' => ['Item tambahan', 'admin.rental.addons.index', null],
            'App\Models\FinanceEntry' => ['Entri buku kas', 'admin.rental.cashbook.index', null],
            'App\Models\RentalPaymentSetting' => ['Rekening pembayaran', 'admin.rental.payment-settings.edit', null],
        ];

        if (! isset($peta[$tipe])) {
            return ['label' => class_basename($tipe).' #'.$id, 'url' => null];
        }

        [$label, $rute, $jangkar] = $peta[$tipe];

        $url = null;
        try {
            $url = route($rute).($jangkar !== null ? $jangkar.$id : '');
        } catch (\Throwable) {
            $url = null;
        }

        return ['label' => $label, 'url' => $url];
    }

    /** "product_variant" → "Product variant"; dipakai sebagai jalan terakhir. */
    private static function manusiawi(string $teks): string
    {
        $teks = trim(str_replace(['_', '.'], ' ', $teks));

        return $teks === '' ? '' : ucfirst($teks);
    }
}
