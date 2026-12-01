<?php
namespace App\Http\Controllers;

use App\Models\RentalCategory;
use App\Models\RentalProduct;
use App\Models\RentalProductImage;
use App\Models\RentalProductVariant;
use App\Models\RentalDurationPackage;
use App\Models\RentalOrderUnit;
use App\Services\RentalAvailability;
use App\Support\Audit;
use App\Support\SearchText;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class RentalCatalogController extends Controller
{
    public function index(Request $request, RentalAvailability $availability)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:160'], 'category' => ['nullable', 'integer', 'min:1'],
            // `after_or_equal` tidak dipakai: bila salah satu tanggal dikirim
            // sebagai array, Laravel melempar TypeError saat membandingkan.
            // Urutan tanggal diperiksa di validateRentalPeriod().
            'starts_on' => ['nullable', 'required_with:ends_on', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'required_with:starts_on', 'date_format:Y-m-d'],
        ]);
        $dates = ! empty($filters['starts_on']) ? ['starts_on' => $filters['starts_on'], 'ends_on' => $filters['ends_on']] : null;
        if ($dates) $this->validateRentalPeriod($dates);
        $categories = RentalCategory::where('is_active', true)->orderBy('name')->get();
        $queryQ = trim((string) ($filters['q'] ?? ''));

        /*
         * Satu penutup untuk kedua cabang (dengan/tanpa tanggal): kueri yang
         * sama dipakai lagi bila kata kuncinya perlu dikoreksi. Dulu kata kunci
         * yang salah ketik langsung berakhir di "Tidak ada papan yang cocok",
         * tanpa jalan keluar selain menghapus filter.
         */
        $bangun = function (?string $kataKunci) use ($request, $filters, $dates, $availability) {
            $query = RentalProduct::with(['category', 'variants', 'images'])->withCount(['likes', 'reviews'])->withAvg('reviews', 'rating')
                ->when($request->user()?->role === 'customer', fn ($q) => $q->withExists(['likes as liked_by_customer' => fn ($likes) => $likes->where('user_id', $request->user()->id)]))
                ->where('is_active', true)
                ->whereHas('category', fn ($q) => $q->where('is_active', true))
                ->when($kataKunci !== null && $kataKunci !== '', fn ($q) => $q->where('name', 'like', '%'.$kataKunci.'%'))
                ->when(! empty($filters['category']), fn ($q) => $q->where('rental_category_id', $filters['category']))
                ->latest()->orderByDesc('id');

            if (! $dates) {
                return $query->paginate(12)->withQueryString();
            }

            // Filter before pagination so full pages never hide available items.
            $candidates = $query->where('stock', '>', 0)->get();
            $available = $availability->minimumAvailableForProducts($candidates, $dates['starts_on'], $dates['ends_on']);
            $matching = $candidates->filter(function ($product) use ($available) {
                $product->available_for_period = $available[$product->id];
                return $product->available_for_period > 0;
            })->values();
            $page = max(1, (int) LengthAwarePaginator::resolveCurrentPage());

            return new LengthAwarePaginator($matching->forPage($page, 12)->values(), $matching->count(), 12, $page, ['path' => $request->url(), 'query' => $request->query()]);
        };

        $products = $bangun($queryQ);

        // Salah ketik: cari kata terdekat dari nama papan aktif, tampilkan
        // hasilnya, dan katakan terus terang bahwa kata kuncinya dikoreksi.
        $koreksi = null;
        if ($queryQ !== '' && $products->total() === 0) {
            $koreksi = SearchText::koreksi($queryQ, $this->namaPapanAktif());
            if ($koreksi !== null) {
                $products = $bangun($koreksi)->appends(array_merge($request->query(), ['q' => $koreksi]));
                if ($products->total() === 0) {
                    $koreksi = null;
                }
            }
        }

        // Kalender filter hanya memblokir tanggal yang penuh untuk SEMUA papan,
        // bukan untuk satu produk: filter ini mencari papan mana saja yang kosong.
        $blockedDates = $availability->datesWithNoAvailableProduct(
            RentalProduct::with('variants')->where('is_active', true)->whereHas('category', fn ($q) => $q->where('is_active', true))->get(['id', 'stock'])
        );
        /*
         * "Mulai Rp …" di hero dihitung dari data yang benar-benar ada di
         * katalog: papan aktif termurah pada kategori aktif. Tidak ada angka
         * yang ditulis tangan, dan bila katalog kosong (atau harga termurah 0)
         * barisnya tidak ditampilkan sama sekali — lebih baik diam daripada
         * menawarkan angka yang tidak bisa dipesan.
         */
        $termurah = RentalProduct::query()
            ->where('is_active', true)
            ->where('base_price', '>', 0)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->orderBy('base_price')->orderBy('id')
            ->first(['id', 'base_price', 'price_unit']);

        /*
         * Nama papan sengaja TIDAK ikut dikirim: hero tampil sebelum filter
         * tanggal/kategori diterapkan pada daftar, dan pengujian ketersediaan
         * (`RentalDateFilteringTest`) mewajibkan papan yang penuh pada tanggal
         * terpilih tidak muncul sama sekali di halaman — termasuk di hero.
         */
        $mulaiDari = $termurah ? [
            'harga' => (int) $termurah->base_price,
            'unit' => $termurah->price_unit === 'day' ? 'hari' : 'acara',
        ] : null;

        return view('catalog.index', compact('products', 'categories', 'dates', 'blockedDates', 'queryQ', 'koreksi', 'mulaiDari'));
    }

    /**
     * Peta situs XML untuk mesin pencari.
     *
     * Hanya halaman yang memang terbuka bagi perayap: etalase dan tiap papan
     * yang aktif di kategori aktif. Halaman pesanan, akun, dan panel admin
     * memang tertutup di robots.txt, jadi tidak didaftarkan di sini.
     */
    public function sitemap(Request $request)
    {
        $products = RentalProduct::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->whereNotNull('updated_at')
            ->orderByDesc('updated_at')
            ->get(['id', 'updated_at']);

        $terakhir = $products->max('updated_at');

        /*
         * Cache pendek + ETag: papan yang baru dinonaktifkan tidak boleh masih
         * ditawarkan perayap selama satu jam penuh (itu sumber error "404"
         * yang paling sering terlewat). Perayap yang datang lagi cukup membawa
         * `If-None-Match` dan dibalas 304 tanpa isi.
         */
        /*
         * Deklarasi XML dibuat di sini, bukan ditulis di berkas Blade. Di dalam
         * `.blade.php`, urutan `<?xml` dibaca linter PHP sebagai tag pembuka
         * pendek (short open tag) sehingga VS Code melaporkan tiga galat palsu
         * — "unexpected token 'version'", "undefined constant 'version'",
         * "undefined constant 'encoding'" — padahal PHP tidak pernah menyentuh
         * berkas itu sebagai kode: `{!! ... !!}` hanya mencetak string.
         */
        $deklarasi = '<?xml version="1.0" encoding="UTF-8"?>';

        $respons = response()
            ->view('catalog.sitemap', compact('products', 'deklarasi'))
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=300, stale-while-revalidate=3600');

        $respons->setEtag(sha1($products->pluck('id')->implode(',').'|'.($terakhir?->getTimestamp() ?? 0)));
        if ($terakhir !== null) {
            $respons->setLastModified($terakhir->toDateTime());
        }

        if ($respons->isNotModified($request)) {
            return $respons;
        }

        return $respons;
    }

    private function validateRentalPeriod(array $data): void
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['starts_on'], 'Asia/Jakarta');
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $data['ends_on'], 'Asia/Jakarta');
        // Urutan tanggal menempel pada kolom pengembalian; sisa aturannya
        // (masa lalu, jendela satu tahun, durasi) dipusatkan di service.
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['ends_on' => 'Tanggal pengembalian tidak boleh sebelum tanggal acara dan penerimaan.']);
        }
        RentalAvailability::assertBookablePeriod($data['starts_on'], $data['ends_on']);
    }

    public function show(Request $request, RentalProduct $product, RentalAvailability $availability)
    {
        abort_unless($product->is_active && $product->category->is_active, 404);
        $product->loadCount(['likes', 'reviews'])->loadAvg('reviews', 'rating');
        if ($request->user()?->role === 'customer') $product->loadExists(['likes as liked_by_customer' => fn ($likes) => $likes->where('user_id', $request->user()->id)]);
        $product->load([
            'packages' => fn ($query) => $query->where('is_active', true),
            'variants' => fn ($query) => $query->where('is_active', true),
            'images',
        ]);
        $available = null;
        if ($request->has('starts_on') || $request->has('ends_on')) {
            $data = $request->validate(['starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d']]);
            $this->validateRentalPeriod($data);
            $available = $availability->minimumAvailable($product, $data['starts_on'], $data['ends_on']);
        }
        // Tanggal yang sudah dibooking tidak boleh dipilih lagi di kalender.
        $bookedDates = $availability->fullyBookedDates($product);
        return view('catalog.show', compact('product', 'available', 'bookedDates'));
    }

    /**
     * Ketersediaan terbaru untuk kalender pemesanan. Dipanggil klien saat
     * kalender dibuka, supaya tanggal yang baru dibooking orang lain ikut
     * terkunci tanpa memuat ulang halaman.
     */
    public function availability(RentalProduct $product, RentalAvailability $availability)
    {
        abort_unless($product->is_active && $product->category?->is_active, 404);

        return response()->json([
            'product_id' => $product->id,
            'stock' => (int) $product->stock,
            // Stok per warna ikut dikirim supaya pemilih warna di halaman
            // detail bisa menandai warna yang sudah habis tanpa memuat ulang.
            'variants' => $product->variants()->where('is_active', true)->get(['id', 'name', 'color', 'stock'])
                ->map(fn ($variant) => ['id' => $variant->id, 'name' => $variant->name, 'color' => $variant->color, 'stock' => (int) $variant->stock])->values(),
            'blocked' => $availability->fullyBookedDates($product),
            'fetched_at' => now('Asia/Jakarta')->toIso8601String(),
        ])->header('Cache-Control', 'no-store, max-age=0');
    }

    public function admin(Request $request)
    {
        // Penyaring dikerjakan server, bukan di peramban: daftar papan
        // berhalaman, jadi menyaring di peramban hanya akan menyaring dua puluh
        // baris yang kebetulan sedang tampil — papan di halaman berikutnya
        // seolah hilang. Kata kunci & kategori ikut dibawa paginasi lewat
        // `withQueryString()`.
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'category' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'in:aktif,nonaktif'],
        ]);

        $kataKunci = trim((string) ($filters['q'] ?? ''));
        $kategori = isset($filters['category']) ? (int) $filters['category'] : null;
        $status = $filters['status'] ?? null;

        // `withCount` dipakai tombol hapus: kategori yang masih berisi papan
        // dan papan yang sudah pernah dipesan tidak boleh dihapus, jadi panel
        // menampilkan alasannya, bukan membiarkan admin menekan tombol yang
        // pasti gagal.
        $categories = RentalCategory::withCount('products')->orderBy('name')->get();

        $products = RentalProduct::with(['category', 'packages' => fn ($q) => $q->withCount('orderUnits'), 'variants', 'images.variant'])
            ->withCount('orderUnits')
            ->when($kataKunci !== '', fn ($q) => $q->where('name', 'like', '%'.$kataKunci.'%'))
            ->when($kategori !== null, fn ($q) => $q->where('rental_category_id', $kategori))
            ->when($status === 'aktif', fn ($q) => $q->where('is_active', true))
            ->when($status === 'nonaktif', fn ($q) => $q->where('is_active', false))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('catalog.admin', [
            'categories' => $categories,
            'products' => $products,
            'kataKunci' => $kataKunci,
            'kategoriTerpilih' => $kategori,
            'statusTerpilih' => $status,
            'filterAktif' => $kataKunci !== '' || $kategori !== null || $status !== null,
            /* Angka ringkasan dihitung dari SELURUH katalog, bukan dari hasil
               saringan — kalau ikut tersaring, angkanya berubah setiap kali
               admin mencari satu nama dan tidak lagi bisa dipakai sebagai
               gambaran katalog. */
            'ringkasan' => [
                'total' => RentalProduct::count(),
                'aktif' => RentalProduct::where('is_active', true)->count(),
                'tanpaFoto' => RentalProduct::whereNull('image_path')->whereDoesntHave('images')->count(),
                'totalFoto' => RentalProductImage::count(),
                'kategoriKosong' => $categories->where('products_count', 0)->count(),
            ],
        ]);
    }

    public function categoryStore(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120', 'unique:rental_categories,name']]);
        DB::transaction(function () use ($data) {
            $category = RentalCategory::create($data);
            Audit::log('rental.catalog.category.create', $category, after: $category->refresh()->only(['name', 'is_active']));
        });
        return back()->with('success', 'Kategori berhasil ditambahkan.');
    }

    public function categoryUpdate(Request $request, RentalCategory $category)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120', Rule::unique('rental_categories', 'name')->ignore($category->id)]]);
        DB::transaction(function () use ($category, $data) {
            $locked = RentalCategory::lockForUpdate()->findOrFail($category->id);
            $before = $locked->only(['name', 'is_active']);
            $locked->update($data);
            Audit::log('rental.catalog.category.update', $locked, before: $before, after: $locked->only(['name', 'is_active']));
        });
        return back()->with('success', 'Kategori berhasil diperbarui.');
    }

    /**
     * Hapus kategori yang benar-benar kosong.
     *
     * `rental_products.rental_category_id` memakai `restrictOnDelete`, jadi
     * menghapus kategori yang masih berisi papan akan gagal di tingkat basis
     * data dengan pesan SQL. Diperiksa lebih dulu supaya admin menerima
     * kalimat yang bisa ditindaklanjuti.
     */
    public function categoryDestroy(RentalCategory $category)
    {
        $jumlahPapan = RentalProduct::where('rental_category_id', $category->id)->count();
        if ($jumlahPapan > 0) {
            throw ValidationException::withMessages([
                'category' => 'Kategori ini masih berisi '.$jumlahPapan.' papan. Pindahkan atau hapus papannya dulu, atau nonaktifkan kategori — katalog tetap menyembunyikannya.',
            ]);
        }

        DB::transaction(function () use ($category) {
            $locked = RentalCategory::lockForUpdate()->findOrFail($category->id);
            $before = $locked->only(['name', 'is_active']);
            $locked->delete();
            Audit::log('rental.catalog.category.delete', null, before: $before, summary: 'Kategori dihapus: '.$before['name']);
        });

        return back()->with('success', 'Kategori '.$category->name.' dihapus.');
    }

    public function categoryToggle(RentalCategory $category)
    {
        DB::transaction(function () use ($category) {
            $locked = RentalCategory::lockForUpdate()->findOrFail($category->id);
            $before = $locked->only(['name', 'is_active']);
            $locked->update(['is_active' => ! $locked->is_active]);
            Audit::log('rental.catalog.category.toggle', $locked, before: $before, after: $locked->only(['name', 'is_active']));
        });
        return back()->with('success', 'Status kategori diperbarui.');
    }

    public function packageStore(Request $request, RentalProduct $product)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'days' => ['required', 'integer', 'min:1', 'max:366'], 'price' => ['required', 'integer', 'min:0', 'max:100000000']]);
        DB::transaction(function () use ($product, $data) {
            $package = $product->packages()->create($data);
            Audit::log('rental.catalog.package.create', $package, after: $package->refresh()->only(['rental_product_id', 'name', 'days', 'price', 'is_active']));
        });
        return back()->with('success', 'Paket durasi ditambahkan.');
    }

    public function packageUpdate(Request $request, RentalDurationPackage $package)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'days' => ['required', 'integer', 'min:1', 'max:366'], 'price' => ['required', 'integer', 'min:0', 'max:100000000']]);
        DB::transaction(function () use ($package, $data) {
            $locked = RentalDurationPackage::lockForUpdate()->findOrFail($package->id);
            $before = $locked->only(['rental_product_id', 'name', 'days', 'price', 'is_active']);
            $locked->update($data);
            Audit::log('rental.catalog.package.update', $locked, before: $before, after: $locked->only(['rental_product_id', 'name', 'days', 'price', 'is_active']));
        });
        return back()->with('success', 'Paket durasi diperbarui; harga pesanan lama tidak berubah.');
    }

    public function packageToggle(RentalDurationPackage $package)
    {
        DB::transaction(function () use ($package) {
            $locked = RentalDurationPackage::lockForUpdate()->findOrFail($package->id);
            $before = $locked->only(['rental_product_id', 'name', 'days', 'price', 'is_active']);
            $locked->update(['is_active' => ! $locked->is_active]);
            Audit::log('rental.catalog.package.toggle', $locked, before: $before, after: $locked->only(['rental_product_id', 'name', 'days', 'price', 'is_active']));
        });
        return back()->with('success', 'Status paket diperbarui.');
    }

    public function productStore(Request $request)
    {
        $data = $this->validateProduct($request);
        $path = $this->storeProductImage($request);
        unset($data['image']);
        if ($path) $data['image_path'] = $path;
        try {
            DB::transaction(function () use ($data) {
                $product = RentalProduct::create($data);
                Audit::log('rental.catalog.product.create', $product, after: $this->productSnapshot($product->refresh()));
            });
        } catch (\Throwable $e) {
            if ($path) Storage::disk('public')->delete($path);
            throw $e;
        }
        return back()->with('success', 'Papan berhasil ditambahkan.');
    }

    public function productUpdate(Request $request, RentalProduct $product)
    {
        $data = $this->validateProduct($request);
        $path = $this->storeProductImage($request);
        unset($data['image']);
        if ($path) $data['image_path'] = $path;
        try {
            $oldPath = DB::transaction(function () use ($product, $data) {
                $locked = RentalProduct::lockForUpdate()->findOrFail($product->id);
                if ((int) $data['stock'] < $locked->stock && \App\Models\RentalOrderUnit::where('rental_product_id', $locked->id)->whereIn('status', \App\Models\RentalOrderUnit::RESERVING_STATUSES)->exists()) {
                    throw ValidationException::withMessages(['stock' => 'Stok tidak dapat dikurangi selama masih ada pesanan yang menahan tanggal (menunggu konfirmasi atau terkonfirmasi).']);
                }
                $before = $this->productSnapshot($locked);
                $oldPath = $locked->image_path;
                $locked->update($data);
                Audit::log('rental.catalog.product.update', $locked, before: $before, after: $this->productSnapshot($locked));
                return $oldPath;
            });
        } catch (\Throwable $e) {
            if ($path) Storage::disk('public')->delete($path);
            throw $e;
        }
        // Hapus hanya foto katalog yang tidak lagi direferensikan produk mana pun.
        if ($path && $oldPath && $oldPath !== $path && preg_match('~^catalog/[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp)$~i', $oldPath)
            && ! RentalProduct::where('image_path', $oldPath)->exists()) {
            Storage::disk('public')->delete($oldPath);
        }
        return back()->with('success', 'Papan berhasil diperbarui.');
    }

    public function toggle(RentalProduct $product)
    {
        DB::transaction(function () use ($product) {
            $locked = RentalProduct::lockForUpdate()->findOrFail($product->id);
            $before = $this->productSnapshot($locked);
            $locked->update(['is_active' => ! $locked->is_active]);
            Audit::log('rental.catalog.product.toggle', $locked, before: $before, after: $this->productSnapshot($locked));
        });
        return back()->with('success', 'Status papan diperbarui.');
    }

    /* ── Varian warna ───────────────────────────────────────────────────────
       Admin mengelola warna per papan: nama, warna, stok, dan foto contoh.
       Harga tidak diatur di sini karena varian memang tidak mengubah harga. */

    /**
     * Hapus papan yang belum pernah dipesan, beserta warna dan paketnya.
     *
     * `rental_order_units.rental_product_id` memakai `restrictOnDelete`: papan
     * yang sudah pernah dipesan tidak boleh hilang karena riwayat pesanan
     * menunjuk ke sana. Untuk papan seperti itu jalannya "Nonaktifkan".
     */
    public function productDestroy(RentalProduct $product)
    {
        $dipakai = RentalOrderUnit::where('rental_product_id', $product->id)->exists();
        if ($dipakai) {
            throw ValidationException::withMessages([
                'product' => 'Papan ini sudah pernah dipesan, jadi tidak bisa dihapus. Nonaktifkan saja: katalog menyembunyikannya dan riwayat pesanan tetap utuh.',
            ]);
        }

        $nama = $product->name;
        $hapus = DB::transaction(function () use ($product, $nama) {
            $locked = RentalProduct::lockForUpdate()->findOrFail($product->id);
            $before = $this->productSnapshot($locked);

            $berkas = [];
            if ($before['image_path']) $berkas[] = $before['image_path'];
            foreach ($locked->variants()->get() as $variant) {
                if ($variant->image_path) $berkas[] = $variant->image_path;
            }
            foreach ($locked->images()->get() as $photo) {
                $berkas[] = $photo->path;
            }

            // Paket menahan produk lewat `restrictOnDelete`; warna ikut cascade,
            // tetapi dihapus eksplisit agar berkas fotonya ikut dibersihkan.
            // Relasi memakai `orderBy`, dan `DELETE ... ORDER BY` tidak sah di
            // MySQL tanpa LIMIT — jadi dihapus lewat kueri biasa.
            RentalDurationPackage::where('rental_product_id', $locked->id)->delete();
            // Foto galeri ikut cascade, tetapi barisnya dihapus lebih dulu agar
            // berkasnya tercatat pada daftar yang dibersihkan di luar transaksi.
            RentalProductImage::where('rental_product_id', $locked->id)->delete();
            RentalProductVariant::where('rental_product_id', $locked->id)->delete();

            Audit::log('rental.catalog.product.delete', null, before: $before, summary: 'Papan dihapus: '.$nama);
            $locked->delete();

            return $berkas;
        });

        foreach (array_unique($hapus) as $path) {
            if (str_starts_with($path, 'catalog/')) Storage::disk('public')->delete($path);
        }

        return back()->with('success', 'Papan '.$nama.' dihapus dari katalog.');
    }

    /**
     * Hapus paket durasi yang belum pernah dipakai pesanan.
     */
    public function packageDestroy(RentalDurationPackage $package)
    {
        $dipakai = RentalOrderUnit::where('rental_duration_package_id', $package->id)->exists();
        if ($dipakai) {
            throw ValidationException::withMessages([
                'package' => 'Paket ini sudah pernah dipakai pesanan. Nonaktifkan saja agar tidak muncul lagi di halaman papan.',
            ]);
        }

        DB::transaction(function () use ($package) {
            $locked = RentalDurationPackage::lockForUpdate()->findOrFail($package->id);
            $before = $locked->only(['rental_product_id', 'name', 'days', 'price', 'is_active']);
            $locked->delete();
            Audit::log('rental.catalog.package.delete', null, before: $before, summary: 'Paket durasi dihapus: '.$before['name']);
        });

        return back()->with('success', 'Paket durasi dihapus.');
    }

    public function variantStore(Request $request, RentalProduct $product)
    {
        $data = $this->validateVariant($request, $product);
        $path = $this->storeVariantImage($request);
        if ($path) $data['image_path'] = $path;

        try {
            DB::transaction(function () use ($product, $data) {
                $variant = $product->variants()->create($data);
                Audit::log('rental.catalog.variant.create', $variant, after: $this->variantSnapshot($variant->refresh()));
            });
        } catch (\Throwable $e) {
            if ($path) Storage::disk('public')->delete($path);
            throw $e;
        }

        return back()->with('success', 'Warna ditambahkan. Pelanggan bisa memilihnya di katalog.');
    }

    public function variantUpdate(Request $request, RentalProductVariant $variant)
    {
        $data = $this->validateVariant($request, $variant->product, $variant);
        $path = $this->storeVariantImage($request);
        if ($path) $data['image_path'] = $path;

        try {
            $oldPath = DB::transaction(function () use ($variant, $data) {
                $locked = RentalProductVariant::lockForUpdate()->findOrFail($variant->id);
                $this->assertVariantStockDecreaseAllowed($locked, (int) $data['stock']);
                $before = $this->variantSnapshot($locked);
                $oldPath = $locked->image_path;
                $locked->update($data);
                Audit::log('rental.catalog.variant.update', $locked, before: $before, after: $this->variantSnapshot($locked));

                return $oldPath;
            });
        } catch (\Throwable $e) {
            if ($path) Storage::disk('public')->delete($path);
            throw $e;
        }

        if ($path && $oldPath && $oldPath !== $path && str_starts_with($oldPath, 'catalog/variants/')
            && ! RentalProductVariant::where('image_path', $oldPath)->exists()) {
            Storage::disk('public')->delete($oldPath);
        }

        return back()->with('success', 'Warna diperbarui; pesanan lama tetap memakai nama warna yang tersimpan.');
    }

    public function variantToggle(RentalProductVariant $variant)
    {
        DB::transaction(function () use ($variant) {
            $locked = RentalProductVariant::lockForUpdate()->findOrFail($variant->id);
            $before = $this->variantSnapshot($locked);
            $locked->update(['is_active' => ! $locked->is_active]);
            Audit::log('rental.catalog.variant.toggle', $locked, before: $before, after: $this->variantSnapshot($locked));
        });

        return back()->with('success', 'Status warna diperbarui.');
    }

    public function variantDestroy(RentalProductVariant $variant)
    {
        // Varian yang masih dipakai pesanan aktif tidak dihapus: riwayatnya
        // memang aman (nullOnDelete), tetapi menghapus warna yang sedang
        // menahan stok akan membuat sisa stok tidak bisa ditelusuri.
        $dipakai = RentalOrderUnit::where('rental_product_variant_id', $variant->id)
            ->whereIn('status', RentalOrderUnit::RESERVING_STATUSES)->exists();
        if ($dipakai) {
            throw ValidationException::withMessages(['variant' => 'Warna ini masih dipakai pesanan yang menahan tanggal. Nonaktifkan saja agar tidak bisa dipilih pelanggan baru.']);
        }

        $path = $variant->image_path;
        $nama = $variant->name;
        // Foto galeri yang terikat warna ini ikut terhapus lewat cascade; berkasnya
        // dikumpulkan lebih dulu supaya tidak tertinggal di penyimpanan.
        $berkasGaleri = RentalProductImage::where('rental_product_variant_id', $variant->id)->pluck('path')->all();
        DB::transaction(function () use ($variant) {
            $locked = RentalProductVariant::lockForUpdate()->findOrFail($variant->id);
            Audit::log('rental.catalog.variant.delete', $locked, before: $this->variantSnapshot($locked));
            $locked->delete();
        });
        if ($path && str_starts_with($path, 'catalog/variants/') && ! RentalProductVariant::where('image_path', $path)->exists()) {
            Storage::disk('public')->delete($path);
        }
        foreach ($berkasGaleri as $berkas) {
            if (str_starts_with($berkas, 'catalog/photos/') && ! RentalProductImage::where('path', $berkas)->exists()) {
                Storage::disk('public')->delete($berkas);
            }
        }

        return back()->with('success', 'Warna '.$nama.' dihapus dari katalog.');
    }

    /* ── Galeri foto ────────────────────────────────────────────────────────
       Satu papan boleh punya banyak foto; tiap foto boleh terikat ke satu
       warna. Foto umum (tanpa warna) tetap tampil untuk semua warna, jadi
       admin tidak perlu mengunggah foto rangkaian yang sama berulang kali. */

    /**
     * Unggah satu atau beberapa foto sekaligus, opsional untuk satu warna.
     */
    public function photoStore(Request $request, RentalProduct $product)
    {
        $data = $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:8'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'variant_id' => ['nullable', 'integer'],
            'alt' => ['nullable', 'string', 'max:160'],
            // Warna baru boleh dibuat langsung dari sini: admin yang baru
            // memotret satu warna tidak perlu kembali ke bagian varian.
            'new_variant_name' => ['nullable', 'string', 'max:60'],
            'new_variant_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'new_variant_stock' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ], [
            'new_variant_color.regex' => 'Warna harus berupa kode heksa seperti #85092d.',
            'photos.required' => 'Pilih dulu foto yang mau diunggah.',
            'photos.max' => 'Sekali unggah paling banyak 8 foto. Ulangi untuk sisanya.',
            'photos.*.image' => 'Berkas yang dipilih bukan gambar.',
            'photos.*.mimes' => 'Foto harus JPG, PNG, atau WebP.',
            'photos.*.max' => 'Ukuran tiap foto paling besar 5 MB.',
        ]);

        $namaWarnaBaru = trim((string) ($data['new_variant_name'] ?? ''));
        if ($namaWarnaBaru !== '' && ! empty($data['variant_id'])) {
            throw ValidationException::withMessages([
                'new_variant_name' => 'Pilih warna yang sudah ada, atau isi warna baru — tidak keduanya.',
            ]);
        }
        if ($namaWarnaBaru !== '' && $product->variants()->where('name', $namaWarnaBaru)->exists()) {
            throw ValidationException::withMessages([
                'new_variant_name' => 'Papan ini sudah punya warna bernama ".$namaWarnaBaru.". Pilih warna itu di daftar, atau pakai nama lain.',
            ]);
        }

        $variant = null;
        if (! empty($data['variant_id'])) {
            $variant = $product->variants()->whereKey((int) $data['variant_id'])->first();
            if (! $variant) {
                throw ValidationException::withMessages(['variant_id' => 'Warna yang dipilih bukan milik papan ini. Muat ulang halaman lalu coba lagi.']);
            }
        }

        $alt = trim((string) ($data['alt'] ?? ''));
        $jalur = [];
        try {
            DB::transaction(function () use ($request, $product, $variant, $alt, $namaWarnaBaru, $data, &$jalur) {
                if ($namaWarnaBaru !== '' && ! $variant) {
                    $variant = $product->variants()->create([
                        'name' => $namaWarnaBaru,
                        'color' => (string) ($data['new_variant_color'] ?? '#85092d'),
                        'stock' => (int) ($data['new_variant_stock'] ?? 0),
                        'sort_order' => (int) $product->variants()->max('sort_order') + 1,
                        'is_active' => true,
                    ]);
                    Audit::log('rental.catalog.variant.create', $variant, after: $this->variantSnapshot($variant->refresh()));
                }

                $urut = (int) RentalProductImage::where('rental_product_id', $product->id)->max('sort_order');
                foreach ($request->file('photos') as $berkas) {
                    $path = $berkas->store('catalog/photos', 'public');
                    if (! $path) {
                        throw ValidationException::withMessages(['photos' => 'Foto tidak dapat disimpan. Silakan coba lagi.']);
                    }
                    $jalur[] = $path;
                    RentalProductImage::create([
                        'rental_product_id' => $product->id,
                        'rental_product_variant_id' => $variant?->id,
                        'path' => $path,
                        'alt' => $alt !== '' ? $alt : null,
                        'sort_order' => ++$urut,
                    ]);
                }

                Audit::log('rental.catalog.photo.create', $product, after: [
                    'jumlah' => count($jalur),
                    'warna' => $variant?->name,
                ], summary: count($jalur).' foto ditambahkan ke '.$product->name.($variant ? ' (warna '.$variant->name.')' : ' (semua warna)'));
            });
        } catch (\Throwable $e) {
            foreach ($jalur as $path) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }

        $jumlah = count($jalur);

        return back()->with('success', $jumlah.' foto ditambahkan'.($variant ? ' untuk warna '.$variant->name : ' untuk semua warna').'.');
    }

    /**
     * Ubah satu foto: pindah warna, ganti teks alternatif, atau jadikan utama.
     *
     * "Jadikan utama" menaikkan foto ke urutan pertama dengan menggeser nomor
     * urut yang lain, bukan menyimpan angka negatif — kolomnya bilangan bulat
     * tanpa tanda.
     */
    public function photoUpdate(Request $request, RentalProductImage $photo)
    {
        $data = $request->validate([
            'variant_id' => ['nullable', 'integer'],
            'alt' => ['nullable', 'string', 'max:160'],
            'primary' => ['nullable', 'boolean'],
        ]);

        $variantId = null;
        if (! empty($data['variant_id'])) {
            $variant = RentalProductVariant::where('rental_product_id', $photo->rental_product_id)
                ->whereKey((int) $data['variant_id'])->first();
            if (! $variant) {
                throw ValidationException::withMessages(['variant_id' => 'Warna itu bukan milik papan ini.']);
            }
            $variantId = $variant->id;
        }

        $alt = trim((string) ($data['alt'] ?? ''));

        DB::transaction(function () use ($photo, $variantId, $alt, $data) {
            $locked = RentalProductImage::lockForUpdate()->findOrFail($photo->id);
            $before = $locked->only(['rental_product_variant_id', 'alt', 'sort_order']);
            $locked->update([
                'rental_product_variant_id' => $variantId,
                'alt' => $alt !== '' ? $alt : null,
            ]);

            if (! empty($data['primary'])) {
                RentalProductImage::where('rental_product_id', $locked->rental_product_id)
                    ->where('id', '!=', $locked->id)
                    ->increment('sort_order');
                $locked->update(['sort_order' => 0]);
            }

            Audit::log('rental.catalog.photo.update', $locked, before: $before, after: $locked->only(['rental_product_variant_id', 'alt', 'sort_order']));
        });

        return back()->with('success', 'Foto diperbarui.');
    }

    public function photoDestroy(RentalProductImage $photo)
    {
        $path = $photo->path;

        DB::transaction(function () use ($photo) {
            $locked = RentalProductImage::lockForUpdate()->findOrFail($photo->id);
            $before = $locked->only(['rental_product_id', 'rental_product_variant_id', 'path', 'alt', 'sort_order']);
            $locked->delete();
            Audit::log('rental.catalog.photo.delete', null, before: $before, summary: 'Foto galeri dihapus');
        });

        if ($path && str_starts_with($path, 'catalog/photos/') && ! RentalProductImage::where('path', $path)->exists()) {
            Storage::disk('public')->delete($path);
        }

        return back()->with('success', 'Foto dihapus dari galeri.');
    }

    private function validateVariant(Request $request, RentalProduct $product, ?RentalProductVariant $variant = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('rental_product_variants', 'name')
                ->where(fn ($query) => $query->where('rental_product_id', $product->id))
                ->ignore($variant?->id)],
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'stock' => ['required', 'integer', 'min:0', 'max:10000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'color.regex' => 'Warna harus berupa kode heksa seperti #85092d.',
            'name.unique' => 'Nama warna ini sudah dipakai papan yang sama.',
        ]);
        unset($data['image']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }

    private function assertVariantStockDecreaseAllowed(RentalProductVariant $variant, int $stock): void
    {
        if ($stock >= (int) $variant->stock) return;
        $menahan = RentalOrderUnit::where('rental_product_variant_id', $variant->id)
            ->whereIn('status', RentalOrderUnit::RESERVING_STATUSES)
            ->where('ends_on', '>=', now('Asia/Jakarta')->toDateString())
            ->exists();
        if ($menahan) {
            throw ValidationException::withMessages(['stock' => 'Stok warna tidak dapat dikurangi selama masih ada pesanan yang menahan tanggal.']);
        }
    }

    private function storeVariantImage(Request $request): ?string
    {
        if (! $request->hasFile('image')) return null;
        $path = $request->file('image')->store('catalog/variants', 'public');
        if (! $path) throw ValidationException::withMessages(['image' => 'Foto warna tidak dapat disimpan. Silakan coba lagi.']);

        return $path;
    }

    private function variantSnapshot(RentalProductVariant $variant): array
    {
        return $variant->only(['rental_product_id', 'name', 'color', 'image_path', 'stock', 'sort_order', 'is_active']);
    }

    private function storeProductImage(Request $request): ?string
    {
        if (! $request->hasFile('image')) return null;
        $path = $request->file('image')->store('catalog', 'public');
        if (! $path) throw ValidationException::withMessages(['image' => 'Foto tidak dapat disimpan. Silakan coba lagi.']);
        return $path;
    }

    private function productSnapshot(RentalProduct $product): array
    {
        return $product->only(['rental_category_id', 'name', 'size', 'description', 'base_price', 'price_unit', 'stock', 'image_path', 'is_active']);
    }

    private function validateProduct(Request $request): array
    {
        return $request->validate([
            'rental_category_id' => ['required', Rule::exists('rental_categories', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:160'], 'size' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:3000'], 'base_price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'price_unit' => ['required', Rule::in(['day', 'event'])], 'stock' => ['required', 'integer', 'min:0', 'max:10000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
    }

    /**
     * Nama papan aktif untuk mengoreksi salah ketik.
     *
     * Dibatasi 300 baris: usulan koreksi hanya perlu kandidat terdekat, dan
     * memuat seluruh katalog ke memori pada setiap pencarian kosong bukan
     * pertukaran yang sepadan.
     *
     * @return array<int, string>
     */
    private function namaPapanAktif(): array
    {
        return RentalProduct::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->limit(300)
            ->pluck('name')
            ->all();
    }
}
