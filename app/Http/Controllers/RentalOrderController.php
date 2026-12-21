<?php
namespace App\Http\Controllers;

use App\Models\RentalAddon;
use App\Models\RentalOrder;
use App\Models\RentalOrderUnit;
use App\Models\RentalOrderReference;
use App\Models\RentalProduct;
use App\Models\RentalUnitScheduleRequest;
use App\Models\RentalDurationPackage;
use App\Models\RentalUniversity;
use App\Models\RentalPayment;
use App\Models\RentalPaymentSetting;
use App\Models\User;
use App\Models\Voucher;
use App\Services\RentalAvailability;
use App\Services\RentalVouchers;
use App\Services\RentalPaymentDeadline;
use App\Services\RentalNotifications;
use App\Services\XenditReservationProtection;
use App\Support\LegacyOrderReferences;
use App\Support\SearchText;
use App\Support\UnitPaymentState;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RentalOrderController extends Controller
{
    public function create(Request $request, RentalAvailability $availability)
    {
        $cart = $request->session()->get('rental_cart', []);
        if (! $cart) return redirect()->route('cart.index')->withErrors(['cart' => 'Keranjang masih kosong.']);
        $products = RentalProduct::with(['category', 'variants', 'packages' => fn ($query) => $query->where('is_active', true)])->whereIn('id', array_column($cart, 'product_id'))->get()->keyBy('id');
        foreach ($cart as $entry) {
            $product = $products->get($entry['product_id']);
            if (! $product || ! $product->is_active || ! $product->category?->is_active) {
                return redirect()->route('cart.index')->withErrors(['cart' => 'Ada papan yang tidak lagi tersedia. Hapus unit tersebut dari keranjang sebelum checkout.']);
            }
            // Pilihan warna lama tidak boleh hilang diam-diam sekalipun
            // warna aktif terakhir sudah dinonaktifkan.
            if (! empty($entry['variant_id']) && ! $product->findVariant($entry['variant_id'])) {
                return redirect()->route('cart.index')->withErrors(['cart' => 'Ada warna papan yang sudah tidak tersedia. Perbarui keranjang sebelum checkout.']);
            }
            // Papan bervarian diperiksa per warna: warna yang habis tidak boleh
            // ikut ke checkout hanya karena warna lain masih ada.
            if ($product->hasVariants()) {
                $variant = $product->findVariant($entry['variant_id'] ?? 0);
                if (! $variant || $variant->stock < 1) {
                    return redirect()->route('cart.index')->withErrors(['cart' => 'Ada warna papan yang sudah habis atau tidak tersedia. Perbarui keranjang sebelum checkout.']);
                }
                continue;
            }
            if ($product->stock < 1) {
                return redirect()->route('cart.index')->withErrors(['cart' => 'Ada papan yang tidak lagi tersedia. Hapus unit tersebut dari keranjang sebelum checkout.']);
            }
        }
        $universities = RentalUniversity::where('is_active', true)->orderBy('name')->get();
        $savedAddresses = $request->user()->customerAddresses()->orderByDesc('is_primary')->orderBy('label')->get()
            ->filter(fn ($address) => mb_strlen($address->full_address) <= 1000);
        // Tanggal yang sudah penuh per produk, agar kalender unit menolaknya.
        $bookedDates = $products->mapWithKeys(fn ($product) => [$product->id => $availability->fullyBookedDates($product)])->all();
        // Isian terakhir dipulihkan bila pelanggan sempat kembali ke keranjang,
        // selama keranjangnya masih sama dan tidak ada isian yang baru gagal.
        $draft = $request->session()->get('rental_checkout_draft');
        if ($draft && ($draft['cart_key'] ?? null) === $this->checkoutCartKey($cart) && ! $request->session()->hasOldInput()) {
            $request->session()->flashInput($draft['input']);
        }
        // Item tambahan global (semua papan), urut sesuai aturan admin.
        $addons = RentalAddon::active()->get();

        return view('rental.checkout', compact('cart', 'products', 'universities', 'savedAddresses', 'bookedDates', 'addons'));
    }

    public function store(Request $request)
    {
        $cart = $request->session()->get('rental_cart', []);
        if (! $cart) throw ValidationException::withMessages(['cart' => 'Keranjang kosong.']);
        // Hanya isian formulir yang perlu dipulihkan. `except()` mengambil
        // all() termasuk UploadedFile; berkas sementara tidak dapat dipulihkan
        // dari sesi dan tidak boleh diserialisasi sebagai bagian dari draf.
        $draftInput = Arr::only($request->input(), ['units', 'terms', 'voucher_code']);
        $request->session()->put('rental_checkout_draft', ['cart_key' => $this->checkoutCartKey($cart), 'input' => $draftInput]);
        $data = $request->validate([
            'units' => ['required', 'array'], 'terms' => ['accepted'],
            'units.*.package_id' => ['nullable', 'integer', 'min:1'],
            'units.*.starts_on' => ['nullable', 'date_format:Y-m-d'],
            'units.*.event_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'units.*.ends_on' => ['required', 'date_format:Y-m-d'],
            'units.*.recipient_name' => ['required', 'string', 'max:160'],
            'units.*.greeting' => ['required', 'string', 'max:1000'],
            'units.*.design_notes' => ['nullable', 'string', 'max:2000'],
            'units.*.delivery_university_id' => ['nullable', 'integer', 'min:1'],
            'units.*.return_university_id' => ['nullable', 'integer', 'min:1'],
            'units.*.delivery_method' => ['required', Rule::in(['delivery', 'pickup'])],
            'units.*.delivery_address' => ['nullable', 'string', 'max:1000'],
            'units.*.return_method' => ['required', Rule::in(['collection', 'dropoff'])],
            'units.*.return_address' => ['nullable', 'string', 'max:1000'],
            // Item tambahan: kunci = id item, nilai = jumlah. 0 berarti tidak dipilih.
            'units.*.addons' => ['nullable', 'array'],
            'units.*.addons.*' => ['nullable', 'integer', 'min:0', 'max:5'],
            // Foto referensi desain: per pesanan, bukan per unit.
            'reference_images' => ['nullable', 'array', 'max:5'],
            // 25 MB per foto: cukup untuk JPEG kamera DSLR/ponsel kelas atas.
            'reference_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:25600'],
            'voucher_code' => ['nullable', 'string', 'max:40'],
        ]);
        if (count($cart) !== count($data['units']) || array_diff(array_keys($cart), array_keys($data['units']))) {
            throw ValidationException::withMessages(['cart' => 'Keranjang berubah. Periksa kembali sebelum mengirim.']);
        }
        foreach (array_keys($cart) as $index => $key) {
            $unit = $data['units'][$key];
            $label = 'Unit '.($index + 1).': ';
            if (! empty($unit['starts_on']) && $unit['starts_on'] !== $unit['event_on']) throw ValidationException::withMessages(['units' => $label.'tanggal acara dan penerimaan harus sama. Muat ulang halaman checkout.']);
            if ($unit['ends_on'] < $unit['event_on']) throw ValidationException::withMessages(['units' => $label.'tanggal pengembalian tidak boleh sebelum tanggal acara dan penerimaan.']);
            // Jendela pemesanan dan durasi memakai aturan yang sama dengan
            // katalog dan keranjang, supaya tanggal di luar kalender tidak
            // bisa lolos lewat permintaan yang disusun manual.
            RentalAvailability::assertBookablePeriod($unit['event_on'], $unit['ends_on'], 'units', $label);
            $data['units'][$key]['starts_on'] = $unit['event_on'];
            if ($unit['delivery_method'] !== 'delivery') $data['units'][$key]['delivery_address'] = null;
            if ($unit['return_method'] !== 'collection') $data['units'][$key]['return_address'] = null;
            if ($unit['delivery_method'] === 'delivery' && empty($unit['delivery_address'])) throw ValidationException::withMessages(['units' => $label.'alamat pengantaran wajib diisi.']);
            if ($unit['return_method'] === 'collection' && empty($unit['return_address'])) throw ValidationException::withMessages(['units' => $label.'alamat pengambilan kembali wajib diisi.']);
            // Batas 5 jenis item per unit. Diperiksa di sini (bukan lewat aturan
            // `max` pada array) supaya pesannya menyebut unit yang salah, bukan
            // "units.1.addons" tanpa konteks.
            $chosenAddons = array_filter((array) ($unit['addons'] ?? []), fn ($quantity) => (int) $quantity > 0);
            if (count($chosenAddons) > 5) throw ValidationException::withMessages(['units' => $label.'pilih maksimal 5 jenis item tambahan per unit.']);
        }
        // Identitas unit keranjang tidak berubah saat permintaan diulang.
        // Data unit juga disimpan sebagai hash agar pengulangan yang berbeda
        // tidak diam-diam dianggap sebagai perubahan pesanan yang telah dibuat.
        $cartKeys = array_keys($cart);
        sort($cartKeys, SORT_STRING);
        $checkoutKey = hash('sha256', json_encode([$request->user()->id, $cartKeys], JSON_THROW_ON_ERROR));
        $units = $data['units'];
        ksort($units);
        foreach ($units as &$values) {
            ksort($values);
            // Urutan kunci item tambahan tidak boleh mengubah hash pesanan.
            if (! empty($values['addons']) && is_array($values['addons'])) ksort($values['addons']);
        }
        unset($values);
        // Kode voucher ikut menjadi bagian isi pesanan: pengiriman ulang dengan
        // kode berbeda harus dianggap sebagai pesanan berbeda, bukan duplikat.
        $voucherCode = mb_strtoupper(trim((string) ($data['voucher_code'] ?? '')));
        $payloadHash = hash('sha256', json_encode([$units, $voucherCode], JSON_THROW_ON_ERROR));
        // Foto referensi disimpan lebih dulu di luar transaksi: transaksi bisa
        // diulang saat deadlock, dan menyimpan berkas di dalamnya bisa
        // menghasilkan duplikat. Bila pesanan sudah ada (kirim ulang), berkas
        // baru dibuang lagi di bawah.
        $referenceFiles = array_values(array_filter((array) $request->file('reference_images', [])));
        // Batas total menjaga satu permintaan checkout tetap wajar untuk
        // php.ini dan kuota disk, walau tiap foto boleh sampai 25 MB.
        $totalReferenceBytes = array_sum(array_map(fn ($file) => $file->getSize(), $referenceFiles));
        if ($totalReferenceBytes > 60 * 1024 * 1024) throw ValidationException::withMessages(['reference_images' => 'Total ukuran foto referensi maksimal 60 MB. Perkecil foto atau unggah lebih sedikit.']);
        $storedReferences = [];
        try {
            // Jika salah satu foto berikutnya gagal, catch juga membersihkan
            // foto yang sudah berhasil disimpan sebelum transaksi dimulai.
            foreach ($referenceFiles as $file) {
                $path = $file->store('rental-references', 'local');
                if (! $path) throw ValidationException::withMessages(['reference_images' => 'Foto referensi tidak dapat disimpan. Silakan coba lagi.']);
                $storedReferences[] = $path;
            }

            [$order, $created] = DB::transaction(function () use ($request, $cart, $data, $checkoutKey, $payloadHash, $voucherCode, $storedReferences) {
                // Serialize checkout pelanggan yang sama, termasuk jika dua request
                // membaca sesi sebelum request pertama mengosongkan keranjang.
                User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $existing = RentalOrder::where('checkout_key', $checkoutKey)->first();
                if ($existing) {
                    if (! hash_equals($existing->checkout_payload_hash ?? '', $payloadHash)) {
                        throw ValidationException::withMessages(['cart' => 'Keranjang ini sudah dikirim dengan detail berbeda. Periksa Pesanan saya sebelum membuat pesanan baru.']);
                    }
                    return [$existing, false];
                }
                // Mengunci produk dalam urutan konsisten dengan konfirmasi stok.
                // Unit pending ikut dihitung karena sejak pesanan dikirim tanggalnya
                // sudah ditahan sampai admin mengonfirmasi atau tenggatnya lewat.
                $products = RentalProduct::with(['category', 'variants'])->whereIn('id', array_column($cart, 'product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                // Item tambahan dikunci sebelum dipakai agar harga yang tersimpan
                // sama dengan yang dihitung; item nonaktif ditolak.
                $requestedAddons = [];
                foreach ($cart as $key => $entry) {
                    foreach (array_keys((array) ($data['units'][$key]['addons'] ?? [])) as $addonId) {
                        if ((int) $addonId > 0) $requestedAddons[(int) $addonId] = true;
                    }
                }
                $addonModels = $requestedAddons
                    ? RentalAddon::whereIn('id', array_keys($requestedAddons))->where('is_active', true)->orderBy('id')->lockForUpdate()->get()->keyBy('id')
                    : collect();
                $rangesByProduct = [];
                foreach ($cart as $key => $entry) {
                    // Varian ikut dikirim ke pemeriksa ketersediaan: pesanan
                    // marun tidak boleh memakan stok putih.
                    $rangesByProduct[$entry['product_id']][] = [
                        'starts_on' => $data['units'][$key]['starts_on'],
                        'ends_on' => $data['units'][$key]['ends_on'],
                        'variant_id' => $entry['variant_id'] ?? null,
                    ];
                }
                foreach ($rangesByProduct as $productId => $ranges) {
                    $product = $products->get($productId);
                    if (! $product || ! $product->is_active || ! $product->category?->is_active || ! app(RentalAvailability::class)->canFitRequested($product, $ranges, true)) {
                        throw ValidationException::withMessages(['cart' => 'Jumlah papan '.($product?->name ?? 'yang dipilih').' tidak tersedia untuk tanggal tersebut. Ubah tanggal atau kurangi unit, lalu coba lagi.']);
                    }
                }
                // Nomor pesanan yang bisa dibaca: BK-261127-001. `make()` membaca
                // jumlah baris tanpa kunci, jadi dua checkout bersamaan bisa
                // memperoleh urutan yang sama; percobaan ulang di bawah menutup
                // celah itu (kolom `reference` unik di basis data).
                $order = null;
                for ($percobaan = 1; $percobaan <= 5; $percobaan++) {
                    try {
                        $order = RentalOrder::create([
                            'reference' => \App\Support\OrderReference::make(),
                            'customer_id' => $request->user()->id,
                            'confirmation_deadline' => now()->addHours(24),
                            'checkout_key' => $checkoutKey,
                            'checkout_payload_hash' => $payloadHash,
                        ]);
                        break;
                    } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                        if ($percobaan === 5) throw $e;
                    }
                }
                $plans = [];
                $addonRowsByKey = [];
                $unitNumber = 0;
                foreach ($cart as $key => $entry) {
                    $unitNumber++;
                    $unitLabel = 'Unit '.$unitNumber.': ';
                    $product = $products->get($entry['product_id']);
                    if (! $product || ! $product->is_active || ! $product->category->is_active) throw ValidationException::withMessages(['cart' => 'Ada papan yang tidak tersedia. Perbarui keranjang.']);
                    // Pilihan eksplisit dari keranjang tidak boleh diabaikan
                    // hanya karena seluruh warna sudah dinonaktifkan.
                    if (! empty($entry['variant_id']) && ! $product->findVariant($entry['variant_id'])) {
                        throw ValidationException::withMessages(['cart' => $unitLabel.'warna papan sudah tidak tersedia. Perbarui keranjang.']);
                    }
                    // Periksa ulang warna yang dibaca di transaksi; konkurensi
                    // perubahan varian masih memerlukan koordinasi dan uji DB.
                    $variant = null;
                    if ($product->hasVariants()) {
                        $variant = $product->findVariant($entry['variant_id'] ?? 0);
                        if (! $variant) throw ValidationException::withMessages(['cart' => $unitLabel.'warna papan sudah tidak tersedia. Perbarui keranjang.']);
                        if ($variant->stock < 1) throw ValidationException::withMessages(['cart' => $unitLabel.'warna '.$variant->name.' sedang kosong. Pilih warna lain.']);
                    } elseif ($product->stock < 1) {
                        throw ValidationException::withMessages(['cart' => 'Ada papan yang tidak tersedia. Perbarui keranjang.']);
                    }
                    $unit = $data['units'][$key];
                    // Item tambahan: jumlah 0 berarti tidak dipilih. Nama dan harga
                    // disalin ke baris pesanan supaya katalog boleh berubah nanti.
                    $addonRows = [];
                    $addonTotal = 0;
                    foreach ((array) ($unit['addons'] ?? []) as $addonId => $quantity) {
                        $quantity = (int) $quantity;
                        if ($quantity < 1) continue;
                        $addon = $addonModels->get((int) $addonId);
                        if (! $addon) throw ValidationException::withMessages(['units' => $unitLabel.'ada item tambahan yang sudah tidak tersedia. Muat ulang halaman checkout.']);
                        $line = (int) $addon->price * $quantity;
                        if ($line > 4294967295) throw ValidationException::withMessages(['units' => $unitLabel.'harga item tambahan melebihi batas sistem.']);
                        $addonRows[] = ['rental_addon_id' => $addon->id, 'name' => $addon->name, 'price' => (int) $addon->price, 'quantity' => $quantity, 'total' => $line];
                        $addonTotal += $line;
                    }
                    if ($addonTotal > 4294967295) throw ValidationException::withMessages(['units' => $unitLabel.'total item tambahan melebihi batas sistem.']);
                    unset($unit['addons']);
                    $addonRowsByKey[$key] = $addonRows;
                    // Durasi sudah divalidasi assertBookablePeriod() sebelum transaksi.
                    $days = (int) Carbon::parse($unit['starts_on'])->diffInDays(Carbon::parse($unit['ends_on'])) + 1;
                    $package = null;
                    if (! empty($unit['package_id'])) {
                        $package = RentalDurationPackage::where('rental_product_id', $product->id)->where('is_active', true)->lockForUpdate()->find($unit['package_id']);
                        if (! $package || (int) $package->days !== $days) throw ValidationException::withMessages(['units' => 'Paket tidak tersedia atau durasi sewa tidak sesuai. Periksa kembali paket dan tanggal.']);
                    }
                    $amount = $package ? (int) $package->price : $product->base_price * ($product->price_unit === 'day' ? $days : 1);
                    if ($amount > 4294967295) throw ValidationException::withMessages(['units' => 'Jumlah biaya sewa melebihi batas sistem.']);
                    $delivery = null; $collection = null;
                    if ($unit['delivery_method'] === 'delivery' && ! empty($unit['delivery_university_id'])) {
                        $delivery = RentalUniversity::where('is_active', true)->lockForUpdate()->find($unit['delivery_university_id']);
                        if (! $delivery) throw ValidationException::withMessages(['units' => 'Universitas pengantaran tidak lagi tersedia.']);
                    }
                    if ($unit['return_method'] === 'collection' && ! empty($unit['return_university_id'])) {
                        $collection = RentalUniversity::where('is_active', true)->lockForUpdate()->find($unit['return_university_id']);
                        if (! $collection) throw ValidationException::withMessages(['units' => 'Universitas pengambilan kembali tidak lagi tersedia.']);
                    }
                    $allFixed = ($unit['delivery_method'] !== 'delivery' || $delivery) && ($unit['return_method'] !== 'collection' || $collection);
                    $hasTransport = $unit['delivery_method'] === 'delivery' || $unit['return_method'] === 'collection';
                    $transport = ['delivery_university' => $delivery?->name, 'delivery_university_fee' => $delivery?->delivery_fee, 'return_university' => $collection?->name, 'return_university_fee' => $collection?->collection_fee];
                    // Putaran 35 — ongkos hanya opsi, bukan gerbang.
                    // Kalau biaya kirim sudah berupa tarif tetap universitas yang
                    // tampil di ringkasan checkout, pelanggan sudah melihat dan
                    // memilihnya: tidak ada yang perlu "disetujui" lagi. Tanpa
                    // ini seluruh pembayaran tertahan di layar "Menunggu
                    // persetujuan ongkos" padahal angkanya tidak pernah berubah.
                    // Penawaran manual (alamat bebas) tetap harus disetujui.
                    if ($hasTransport && $allFixed) $transport += ['transport_quote' => (int) ($delivery?->delivery_fee ?? 0) + (int) ($collection?->collection_fee ?? 0), 'transport_quote_version' => 1, 'transport_quote_note' => 'Tarif universitas sudah tercantum saat checkout.', 'transport_approved_at' => now()];
                    // Unit dibuat setelah potongan voucher diketahui agar setiap
                    // baris unit langsung menyimpan bagian potongannya.
                    $plans[$key] = array_merge($unit, $transport, ['rental_product_id' => $product->id, 'product_name' => $product->name, 'rental_product_variant_id' => $variant?->id, 'variant_name' => $variant?->name, 'variant_color' => $variant?->color, 'unit_price' => $product->base_price, 'price_unit' => $product->price_unit, 'rental_amount' => $amount, 'addon_amount' => $addonTotal, 'rental_duration_package_id' => $package?->id, 'package_name' => $package?->name, 'package_days' => $package?->days]);
                }

                // Voucher: diperiksa dan dikunci di dalam transaksi supaya kuota
                // tidak bisa terpakai dua kali oleh pengiriman bersamaan.
                $vouchers = app(RentalVouchers::class);
                $rentalBase = array_sum(array_map(fn (array $plan) => (int) $plan['rental_amount'], $plans));
                $voucher = null;
                $discount = 0;
                if ($voucherCode !== '') {
                    $voucher = Voucher::where('code', $voucherCode)->lockForUpdate()->first();
                    if (! $voucher) throw ValidationException::withMessages(['voucher_code' => 'Kode voucher tidak dikenal.']);
                    $problem = $vouchers->problem($voucher, $request->user(), $rentalBase, lockUsage: true);
                    if ($problem !== null) throw ValidationException::withMessages(['voucher_code' => $problem]);
                    $discount = $vouchers->discountFor($voucher, $rentalBase);
                }
                $weights = array_map(fn (array $plan) => (int) $plan['rental_amount'], $plans);
                $allocation = $vouchers->allocate($discount, $weights);
                $order->forceFill([
                    'voucher_id' => $voucher?->id,
                    'voucher_code' => $voucher?->code,
                    'discount_amount' => $discount,
                ])->save();
                foreach ($plans as $planKey => $plan) {
                    $createdUnit = $order->units()->create($plan + ['discount_amount' => (int) ($allocation['rental'][$planKey] ?? 0)]);
                    if (! empty($addonRowsByKey[$planKey])) $createdUnit->addons()->createMany($addonRowsByKey[$planKey]);
                    // Riwayat ongkos tetap mencatat persetujuan otomatis itu,
                    // supaya admin bisa menelusuri dari mana angka ongkir datang.
                    if (! empty($plan['transport_approved_at'])) {
                        $createdUnit->transportQuoteEvents()->create(['action' => 'approve', 'version' => 1, 'amount' => (int) $plan['transport_quote'], 'note' => 'Tarif universitas otomatis disetujui karena sudah tampil saat checkout.', 'recorded_by' => $order->customer_id]);
                    }
                }
                if ($voucher && $discount > 0) {
                    $vouchers->record($voucher, $order, $discount, $request->user()->id);
                    // Ongkos yang sudah disetujui saat checkout ikut menjadi
                    // basis potongan voucher ber-scope "sewa + ongkos". Tanpa
                    // ini potongan ongkos baru dihitung saat admin/pelanggan
                    // menyetujui penawaran — langkah yang kini dilewati.
                    if ($voucher->coversTransport() && collect($plans)->contains(fn (array $plan) => ! empty($plan['transport_approved_at']))) {
                        $vouchers->redistribute($order);
                    }
                }
                foreach ($storedReferences as $path) {
                    $order->references()->create(['image_path' => $path, 'uploaded_by' => $request->user()->id]);
                }
                app(RentalNotifications::class)->admins($order, 'Pesanan sewa baru', 'Pesanan baru menunggu konfirmasi admin.');
                return [$order, true];
            }, 3);
        } catch (\Throwable $e) {
            $this->hapusReferensiBaru($storedReferences);
            throw $e;
        }

        // Pesanan sudah pernah dikirim: foto yang baru diunggah tidak dipakai.
        if (! $created) {
            $this->hapusReferensiBaru($storedReferences);
        }
        $request->session()->forget(['rental_cart', 'rental_checkout_draft']);
        return redirect()->route('rental.orders.show', $order)->with('success', $created ? 'Pesanan dikirim dan menunggu konfirmasi admin. Tanggal sudah ditahan sampai tenggat konfirmasi.' : 'Pesanan ini sudah dikirim sebelumnya. Periksa rinciannya di bawah.');
    }

    /** Hanya membersihkan berkas baru milik permintaan ini, secara best-effort. */
    private function hapusReferensiBaru(array $paths): void
    {
        foreach ($paths as $path) {
            try {
                if (! Storage::disk('local')->delete($path)) {
                    Log::warning('Pembersihan foto referensi checkout gagal', ['path_hash' => hash('sha256', $path)]);
                }
            } catch (\Throwable $error) {
                // Jangan menyembunyikan kegagalan checkout asli dan jangan
                // hentikan upaya membersihkan foto berikutnya.
                Log::warning('Pembersihan foto referensi checkout gagal', [
                    'path_hash' => hash('sha256', $path), 'exception_class' => get_class($error),
                ]);
            }
        }
    }

    /** Kunci keranjang: draf hanya dipulihkan untuk isi keranjang yang sama. */
    private function checkoutCartKey(array $cart): string
    {
        $keys = array_keys($cart);
        sort($keys, SORT_STRING);
        return hash('sha256', json_encode($keys, JSON_THROW_ON_ERROR));
    }

    public function show(Request $request, RentalOrder $order)
    {
        abort_unless($order->customer_id === $request->user()->id, 403);
        // Relasi yang dibaca `UnitJourney::for()` dimuat sekaligus: kartu tiap
        // papan kini menyebut langkah berikutnya, dan tanpa eager-load itu
        // berarti tiga kueri per unit.
        $order->load(['references', 'units' => fn ($query) => $query->orderBy('id'), 'units.previews', 'units.addons', 'units.payments.refunds', 'units.cancellationEvents', 'units.transportQuoteEvents']);
        // Relasi balik diisi dari objek yang sudah ada: `units.order` akan
        // menembak satu kueri per unit untuk data yang sama.
        $order->units->each(fn (RentalOrderUnit $unit) => $unit->setRelation('order', $order));
        $rating = DB::table('rental_order_reviews')->where('rental_order_id', $order->id)->value('rating');
        $likeShare = DB::table('rental_order_like_shares')->where('rental_order_id', $order->id)->first();
        // Suka dari pengunjung tanpa akun ikut dihitung (OrderAppreciation),
        // supaya angka di halaman pesanan sama dengan angka di tautan apresiasi.
        $likeCount = \App\Support\OrderAppreciation::count((int) $order->id);
        return view('rental.show', compact('order', 'rating', 'likeShare', 'likeCount'));
    }

    /** Foto referensi hanya untuk pelanggan pemilik pesanan dan admin. */
    public function referenceImage(Request $request, RentalOrderReference $reference)
    {
        $reference->loadMissing('order');
        $user = $request->user();
        abort_unless($user->role === 'admin' || ($user->role === 'customer' && $reference->order->customer_id === $user->id), 403);
        abort_unless(Storage::disk('local')->exists($reference->image_path), 404);

        return Storage::disk('local')->response($reference->image_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function customerUnit(Request $request, RentalOrder $order, RentalOrderUnit $unit)
    {
        abort_unless($order->customer_id === $request->user()->id, 403);
        abort_unless($unit->rental_order_id === $order->id, 404);
        $unit->load('previews', 'addons', 'payments.refunds', 'payments.corrections', 'progressEvents', 'cancellationEvents', 'transportQuoteEvents.recorder');
        $paymentSettings = RentalPaymentSetting::find(1);
        // Bila prototipe dinyalakan sebelum skema siap, berikan pesan aman;
        // jangan jatuh kembali ke QR lama yang tidak berizin.
        $secureDemoStorageReady = ! (config('rental_demo.secure_links') && app()->environment(['local', 'testing']) && $paymentSettings?->isDemoQris())
            || Schema::hasTable('rental_demo_payment_links');
        $unitNumber = $order->units()->where('id', '<=', $unit->id)->count();
        $productRating = DB::table('rental_product_reviews')->where('rental_order_unit_id', $unit->id)->value('rating');
        // Aturan pembayaran dan tenggat dihitung di sini, bukan di Blade:
        // tampilan hanya membaca hasilnya, sehingga aturan yang sama dapat diuji
        // tanpa merender halaman dan tidak bisa berbeda dari penjaga server.
        $bayar = UnitPaymentState::for($unit);
        $latestPreview = $unit->previews->first();
        $xenditEnabled = \App\Support\XenditTestFeature::enabled();
        $xenditAttempt = null;
        $xenditHasHistory = false;
        $xenditHasReceipt = false;
        $xenditBooked = false;
        if ($xenditEnabled) {
            $attempts = \App\Models\RentalXenditAttempt::query()->where('rental_order_unit_id', $unit->id)->orderBy('id')->limit(2)->get();
            $xenditHasHistory = $attempts->isNotEmpty();
            $xenditAttempt = $attempts->count() === 1 ? $attempts->first() : null;
            $xenditHasReceipt = $xenditAttempt && \App\Models\RentalXenditReceipt::query()->where('rental_xendit_attempt_id', $xenditAttempt->id)->exists();
            $xenditBooked = $xenditAttempt && \App\Models\RentalXenditBooking::query()->where('rental_xendit_attempt_id', $xenditAttempt->id)->exists();
        }
        $xenditCanStart = $xenditEnabled && ! $xenditHasHistory && $unit->status === 'confirmed'
            && ! $unit->payment_review_hold && ! app(\App\Services\RentalPaymentDeadline::class)->isDue($unit)
            && ! in_array($unit->progress, ['handed_over', 'returned'], true) && $bayar->hasOutstanding();
        return view('rental.unit', compact('order', 'unit', 'paymentSettings', 'secureDemoStorageReady', 'unitNumber', 'productRating', 'bayar', 'latestPreview', 'xenditEnabled', 'xenditAttempt', 'xenditHasHistory', 'xenditHasReceipt', 'xenditBooked', 'xenditCanStart'));
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'status' => ['nullable', Rule::in(['pending', 'confirmed', 'cancelled'])],
        ]);
        $queryQ = trim((string) ($filters['q'] ?? ''));

        // Satu penutup untuk pencarian biasa dan pencarian setelah koreksi:
        // hasil salah ketik harus memakai kartu, paginasi, dan hitungan yang
        // persis sama, bukan tampilan kedua yang berbeda.
        $bangun = function (?string $kataKunci) use ($request, $filters) {
            return RentalOrder::where('customer_id', $request->user()->id)
                ->when($kataKunci !== null && $kataKunci !== '', function ($query) use ($kataKunci) {
                    // Wildcard LIKE (%, _) di kata kunci di-escape supaya ketikan
                    // "50%" tidak berubah arti menjadi "semua data".
                    $like = '%'.addcslashes($kataKunci, '%_\\').'%';
                    $query->where(function ($query) use ($like) {
                        $query->where('reference', 'like', $like)
                            // Nomor lama (UUID) tetap dicari: struk yang sudah
                            // dicetak sebelum migrasi memakai nomor itu. Kolom
                            // jejak hanya dipakai bila migrasinya sudah jalan.
                            ->when(LegacyOrderReferences::hasLegacyColumn(), fn ($q) => $q->orWhere('reference_legacy', 'like', $like))
                            ->orWhereHas('units', fn ($units) => $units->where('product_name', 'like', $like)->orWhere('recipient_name', 'like', $like));
                    });
                })
                ->when(! empty($filters['status']), fn ($query) => $query->whereHas('units', fn ($units) => $units->where('status', $filters['status'])))
                ->withCount(['units', 'units as pending_units_count' => fn ($q) => $q->where('status', 'pending'), 'units as confirmed_units_count' => fn ($q) => $q->where('status', 'confirmed'), 'units as cancelled_units_count' => fn ($q) => $q->where('status', 'cancelled'),
                    // Putaran 35: kartu pesanan ikut menampilkan progres yang
                    // sedang berjalan, bukan hanya hitungan status. Dihitung di
                    // query (bukan di view) supaya tidak ada N+1.
                    'units as working_units_count' => fn ($q) => $q->where('status', 'confirmed')->where('progress', 'production'),
                    'units as ready_units_count' => fn ($q) => $q->where('status', 'confirmed')->where('progress', 'ready'),
                    'units as done_units_count' => fn ($q) => $q->where('status', 'confirmed')->where('progress', 'returned')]
                    /*
                     * Tiga keadaan yang menunggu tindakan pelanggan. Dihitung
                     * di query yang sama supaya kartu daftar bisa mengatakan
                     * "ada yang harus kamu kerjakan" tanpa memuat unit dan
                     * tanpa membuka pesanan satu per satu.
                     */
                    + \App\Support\CustomerActions::counts())
                // Nama papan per pesanan untuk kartu daftar; hanya tiga kolom supaya
                // ringan, dan sekaligus mencegah N+1 saat kartu menyebut isinya.
                ->with(['units' => fn ($q) => $q->select('id', 'rental_order_id', 'product_name', 'variant_name')->orderBy('id')])
                ->latest()->orderByDesc('id')->paginate(20)->withQueryString();
        };

        $orders = $bangun($queryQ);

        /*
         * Salah ketik pada nomor pesanan atau nama penerima dulu berakhir di
         * "belum ada pesanan" — padahal pesanannya ada. Kandidat diambil dari
         * pesanan milik pelanggan itu sendiri (maksimal 200), jadi koreksi
         * tidak pernah menyentuh data pelanggan lain.
         */
        $koreksi = null;
        if ($queryQ !== '' && $orders->total() === 0) {
            $kandidat = RentalOrder::where('customer_id', $request->user()->id)
                ->latest()->limit(200)
                ->with(['units' => fn ($q) => $q->select('id', 'rental_order_id', 'product_name', 'recipient_name')])
                ->get(['id', 'reference'])
                ->flatMap(fn (RentalOrder $order) => array_merge(
                    [$order->reference],
                    $order->units->pluck('product_name')->all(),
                    $order->units->pluck('recipient_name')->all()
                ))
                ->filter()
                ->unique()
                ->values()
                ->all();

            $koreksi = SearchText::koreksi($queryQ, $kandidat);
            if ($koreksi !== null) {
                $orders = $bangun($koreksi)->appends(array_merge($request->query(), ['q' => $koreksi]));
                if ($orders->total() === 0) {
                    $koreksi = null;
                }
            }
        }

        /*
         * Bagian "Progres pesananmu" hanya untuk tampilan tanpa filter, dan
         * hanya di halaman pertama.
         *
         * Dua alasan, keduanya pernah salah:
         *
         *  1. Daftar yang sedang disaring harus berisi hasil saringan saja.
         *     Saat bagian ini selalu dihitung, membuka `?status=cancelled`
         *     tetap mencetak referensi pesanan berstatus lain lewat ringkasan
         *     di atasnya — persis yang ditolak RentalCustomerSearchTest.
         *  2. Di halaman kedua bagian itu hanya mengulang ringkasan yang sama,
         *     sehingga ruang atas halaman terpakai untuk hal yang tidak baru.
         *
         * Kuerinya juga tidak dijalankan saat bagian itu tidak tampil: satu
         * query lebih sedikit untuk setiap pencarian dan setiap halaman > 1.
         */
        $trackingTampil = empty($filters['q']) && empty($filters['status']) && $orders->onFirstPage();
        $trackedUnits = $trackingTampil
            ? RentalOrderUnit::with(['order', 'previews', 'payments'])
                ->whereHas('order', fn ($q) => $q->where('customer_id', $request->user()->id))
                ->where('status', 'confirmed')->where('progress', '!=', 'returned')
                ->latest('id')->take(4)->get()
            : collect();

        return view('rental.index', compact('orders', 'filters', 'queryQ', 'koreksi', 'trackedUnits'));
    }

    public function adminIndex(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'status' => ['nullable', Rule::in(['pending', 'confirmed', 'cancelled', 'payment_pending', 'design_pending', 'review', 'transport_quote', 'transport_approval', 'design_initial', 'design_revision', 'seller_cancelled', 'grace', 'return_overdue', 'today', 'schedule'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            // Urutan daftar: `terbaru` (bawaan), `tenggat` (konfirmasi terdekat),
            // atau `acara` (tanggal acara terdekat). Tanpa pilihan ini admin
            // hanya bisa melihat pesanan terbaru, bukan yang paling mendesak.
            'sort' => ['nullable', Rule::in(['tenggat', 'acara'])],
        ]);
        if (! empty($filters['from']) && ! empty($filters['to']) && $filters['to'] < $filters['from']) throw ValidationException::withMessages(['to' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.']);
        // `units.payments` dan `units.previews` dimuat sekaligus: kartu daftar
        // menghitung tugas yang menunggu (bukti bayar, pratinjau desain) tanpa
        // memicu kueri per unit.
        $orders = RentalOrder::with(['customer', 'units.payments', 'units.previews'])
            ->when(! empty($filters['q']), function ($query) use ($filters) {
                // Escape wildcard LIKE seperti pada pencarian pelanggan.
                $term = '%'.addcslashes(trim($filters['q']), '%_\\').'%';
                $query->where(fn ($q) => $q->where('reference', 'like', $term)
                    ->when(LegacyOrderReferences::hasLegacyColumn(), fn ($sub) => $sub->orWhere('reference_legacy', 'like', $term))
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $term)->orWhere('phone', 'like', $term))
                    ->orWhereHas('units', fn ($unit) => $unit->where('product_name', 'like', $term)->orWhere('recipient_name', 'like', $term)));
            })
            ->when(! empty($filters['status']) || ! empty($filters['from']) || ! empty($filters['to']), function ($query) use ($filters) {
                $query->whereHas('units', function ($unit) use ($filters) {
                    $status = $filters['status'] ?? null;
                    if (in_array($status, ['pending', 'confirmed', 'cancelled'], true)) $unit->where('status', $status);
                    if ($status === 'seller_cancelled') $unit->where('status', 'cancelled')->where('cancel_responsibility', 'seller');
                    if ($status === 'grace') $unit->where('status', 'cancelled')->where('cancel_code', 'payment_timeout')->whereNull('deposit_forfeited_at');
                    if ($status === 'return_overdue') $unit->where('status', 'confirmed')->where('progress', 'handed_over')->where('ends_on', '<', now('Asia/Jakarta')->toDateString());
                    if ($status === 'today') {
                        // Definisi "hari ini" hanya ada di `AdminQueues`; di sini
                        // dijabarkan ulang sebagai kondisi `whereHas` karena
                        // kuerinya berjalan di dalam relasi `units`.
                        $hariIni = now('Asia/Jakarta')->toDateString();
                        $unit->where('status', 'confirmed')
                            ->where(fn ($q) => $q
                                ->where(fn ($serah) => $serah->where('progress', 'ready')->where('starts_on', '<=', $hariIni))
                                ->orWhere(fn ($kembali) => $kembali->where('progress', 'handed_over')->where('ends_on', '<=', $hariIni)));
                    }
                    if ($status === 'review') $unit->needsPaymentReview();
                    if ($status === 'schedule') {
                        // Tanpa tabelnya, tidak ada pengajuan: hasil kosong, bukan galat.
                        RentalUnitScheduleRequest::tersedia()
                            ? $unit->whereHas('scheduleRequests', fn ($permintaan) => $permintaan->where('status', 'pending'))
                            : $unit->whereRaw('1 = 0');
                    }
                    if ($status === 'payment_pending') $unit->whereHas('payments', fn ($payment) => $payment->where('status', 'pending'));
                    if ($status === 'design_pending') $unit->where('status', 'confirmed')->whereHas('previews', fn ($preview) => $preview->where('status', 'pending'));
                    if (in_array($status, ['transport_quote', 'transport_approval'], true)) {
                        $unit->whereIn('status', ['pending', 'confirmed'])
                            ->where(fn ($q) => $q->where('delivery_method', 'delivery')->orWhere('return_method', 'collection'))
                            ->whereNull('transport_approved_at');
                        if ($status === 'transport_quote') $unit->whereNull('transport_quote');
                        else $unit->whereNotNull('transport_quote');
                    }
                    if ($status === 'design_initial') $unit->where('status', 'confirmed')->where('progress', 'waiting')->whereDoesntHave('previews');
                    if ($status === 'design_revision') $unit->where('status', 'confirmed')->where('progress', 'waiting')
                        ->whereHas('previews', fn ($preview) => $preview->where('status', 'revision')->whereRaw('rental_design_previews.version = (select max(latest_preview.version) from rental_design_previews as latest_preview where latest_preview.rental_order_unit_id = rental_order_units.id)'));
                    if (! empty($filters['from'])) $unit->where('event_on', '>=', $filters['from']);
                    if (! empty($filters['to'])) $unit->where('event_on', '<=', $filters['to']);
                });
            })
            ->when(($filters['sort'] ?? null) === 'acara', fn ($query) => $query->withMin('units', 'event_on'))
            ->when(($filters['sort'] ?? null) === 'tenggat', fn ($query) => $query
                ->orderByRaw('confirmation_deadline IS NULL')
                ->orderBy('confirmation_deadline')
                ->orderBy('id'))
            ->when(($filters['sort'] ?? null) === 'acara', fn ($query) => $query
                ->orderByRaw('units_min_event_on IS NULL')
                ->orderBy('units_min_event_on')
                ->orderBy('id'))
            // Tanpa pilihan urutan: antrean konfirmasi memakai tenggat terdekat,
            // selebihnya pesanan terbaru — perilaku lama dipertahankan.
            // Filter "Hari ini" diurutkan menurut tanggal kerja unitnya, bukan
            // menurut pesanan terbaru: admin membuka daftar itu untuk tahu mana
            // yang paling telat, bukan mana yang paling baru dibuat.
            ->when(($filters['status'] ?? null) === 'today', fn ($query) => $query
                ->orderByRaw("(select min(case when u.progress = 'handed_over' then u.ends_on else u.starts_on end) from rental_order_units u where u.rental_order_id = rental_orders.id) is null")
                ->orderByRaw("(select min(case when u.progress = 'handed_over' then u.ends_on else u.starts_on end) from rental_order_units u where u.rental_order_id = rental_orders.id)")
                ->orderBy('id'))
            ->when(! isset($filters['sort']), fn ($query) => $query->when(
                ($filters['status'] ?? null) === 'pending',
                fn ($q) => $q->orderBy('confirmation_deadline')->orderBy('id'),
                fn ($q) => $q->latest()->orderByDesc('id')
            ))
            ->paginate(20)->withQueryString();
        // Angka antrean per tahap alur: admin perlu tahu berapa yang menunggu,
        // bukan hanya tautan ke daftar terfilter.
        $antrean = \App\Support\AdminQueues::counts();
        $antreanTotal = \App\Support\AdminQueues::total($antrean);
        // Satu unit bisa masuk dua antrean (menunggu konfirmasi + perlu ongkos),
        // jadi jumlah tugas tidak sama dengan jumlah unit. Keduanya dihitung
        // dari himpunan yang sama oleh `AdminQueues`.
        $antreanUnit = \App\Support\AdminQueues::summary()['units'];

        // Panel "bukti pembayaran menunggu diperiksa" di puncak daftar: tanpa
        // panel ini, memeriksa delapan bukti berarti membuka delapan halaman
        // detail. Dibatasi 12 baris supaya halaman tetap ringan; jumlah
        // selebihnya ditautkan ke daftar tersaring.
        $buktiMenunggu = RentalPayment::with(['unit.order.customer'])
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(12)
            ->get();
        $buktiMenungguTotal = \App\Support\AdminQueues::rule('payment')['count'];

        // Panel "Hari ini": pekerjaan yang tanggalnya jatuh hari ini atau sudah
        // lewat. Dipisahkan dari pil antrean karena pertanyaannya berbeda —
        // bukan "tahap mana yang menunggu", melainkan "apa yang harus saya
        // kerjakan hari ini".
        $antreanHariIni = \App\Support\AdminQueues::today(12);
        $hariIniTotal = \App\Support\AdminQueues::rule('today')['count'];

        // Sisa tagihan untuk semua unit di panel, dalam dua kueri agregat —
        // bukan dua kueri per baris. Rumusnya milik model (`verifiedNetMap()`),
        // jadi angkanya sama dengan yang dipakai saat verifikasi tunggal.
        $unitBukti = $buktiMenunggu->pluck('unit')->filter()->pluck('id')->all();
        $terverifikasiUnit = RentalOrderUnit::verifiedNetMap($unitBukti);

        return view('rental.admin', compact(
            'orders', 'filters', 'antrean', 'antreanTotal', 'antreanUnit',
            'antreanHariIni', 'hariIniTotal',
            'buktiMenunggu', 'buktiMenungguTotal', 'terverifikasiUnit',
        ));
    }

    public function adminShow(RentalOrder $order)
    {
        $order->load(['customer', 'references', 'units.previews', 'units.addons', 'units.payments.refunds', 'units.payments.corrections', 'units.progressEvents.recorder', 'units.cancellationEvents', 'units.transportQuoteEvents.recorder']);
        return view('rental.admin-detail', ['order' => $order, 'filters' => []]);
    }

    public function confirm(Request $request, RentalOrderUnit $unit)
    {
        DB::transaction(function () use ($unit, $request) {
            // Semua konfirmasi untuk produk yang sama diserialisasi pada baris produk.
            $product = RentalProduct::lockForUpdate()->findOrFail($unit->rental_product_id);
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($unit->id);
            if ($unit->status !== 'pending') throw ValidationException::withMessages(['unit' => 'Unit tidak lagi menunggu konfirmasi.']);
            if (! $unit->order->confirmation_deadline->isFuture()) throw ValidationException::withMessages(['unit' => 'Batas konfirmasi telah terlewati.']);
            $special = $unit->needsSpecialConfirmation();
            if ($special && ! $request->boolean('special_confirmation')) throw ValidationException::withMessages(['unit' => 'Jadwal dekat memerlukan persetujuan khusus admin.']);
            app(RentalAvailability::class)->assertAvailable($product, $unit);
            $needsReview = $special && app(RentalPaymentDeadline::class)->isDue($unit);
            $unit->update(['status' => 'confirmed', 'confirmed_at' => now(), 'special_confirmation' => $special, 'payment_review_hold' => $needsReview]);
            app(RentalNotifications::class)->customerForUnit($unit, 'Unit dikonfirmasi', 'Unit '.$unit->product_name.' telah dikonfirmasi; tanggalnya tetap ditahan.');
        });
        return back()->with('success', 'Unit dikonfirmasi dan tanggal tetap ditahan.');
    }

    /** Kunci semua unit sebelum salah satunya mengubah potongan lintas unit. */
    private function lockUnitForTransport(RentalOrderUnit $unit): RentalOrderUnit
    {
        return app(RentalVouchers::class)->lockOrderUnits((int) $unit->rental_order_id)
            ->firstWhere('id', $unit->id) ?? abort(404);
    }

    public function quoteTransport(Request $request, RentalOrderUnit $unit)
    {
        $data = $request->validate(['amount' => ['required', 'integer', 'min:0', 'max:200000000'], 'note' => ['nullable', 'string', 'max:1000']]);
        $free = (int) $data['amount'] === 0;
        DB::transaction(function () use ($unit, $data, $request, $free) {
            $unit = $this->lockUnitForTransport($unit);
            app(XenditReservationProtection::class)->requireNoAttempts($unit, 'transport');
            // Revisi boleh selama belum ada pembayaran sama sekali; persetujuan
            // lama otomatis gugur sehingga pelanggan wajib menyetujui versi baru.
            if (! $unit->transportRequired() || $unit->status === 'cancelled' || $unit->payments()->exists()) {
                throw ValidationException::withMessages(['transport' => 'Ongkos tidak dapat diubah setelah ada pembayaran. Periksa pembayaran atau batalkan unit bila perlu.']);
            }
            $fixed = (int) ($unit->delivery_university_fee ?? 0) + (int) ($unit->return_university_fee ?? 0);
            $allFixed = ($unit->delivery_method !== 'delivery' || $unit->delivery_university_fee !== null) && ($unit->return_method !== 'collection' || $unit->return_university_fee !== null);
            if (($allFixed && (int) $data['amount'] !== $fixed) || (! $allFixed && (int) $data['amount'] < $fixed)) {
                throw ValidationException::withMessages(['transport' => 'Penawaran harus mencakup tarif tetap universitas sesuai pesanan.']);
            }
            // Ongkos nol (mis. diantar gratis karena dekat) tidak masuk akal
            // kalau masih harus disetujui: pelanggan hanya akan melihat layar
            // "menunggu persetujuan" untuk biaya yang tidak ada. Angka nol
            // langsung disetujui admin yang menuliskannya.
            $unit->update(['transport_quote' => $data['amount'], 'transport_quote_version' => $unit->transport_quote_version + 1, 'transport_quote_note' => $data['note'] ?? null, 'transport_approved_at' => $free ? now() : null]);
            $unit->transportQuoteEvents()->create(['action' => 'quote', 'version' => $unit->transport_quote_version, 'amount' => (int) $data['amount'], 'note' => $data['note'] ?? null, 'recorded_by' => $request->user()->id]);
            if ($free) {
                $unit->transportQuoteEvents()->create(['action' => 'approve', 'version' => $unit->transport_quote_version, 'amount' => 0, 'note' => 'Ongkos gratis, tidak perlu persetujuan pelanggan.', 'recorded_by' => $request->user()->id]);
                // Voucher ongkos ikut dihitung ulang supaya potongannya tidak
                // menggantung pada biaya yang tidak pernah ditagih.
                app(RentalVouchers::class)->redistribute($unit->order()->first());
                app(RentalNotifications::class)->customerForUnit($unit, 'Ongkos gratis', 'Pengantaran unit '.$unit->product_name.' tanpa biaya tambahan. Pembayaran bisa dilanjutkan kapan saja.');
            } else {
                app(RentalNotifications::class)->customerForUnit($unit, 'Penawaran ongkos', 'Ongkos untuk unit '.$unit->product_name.' siap diperiksa. Setujui atau ajukan keberatan dengan alasan.');
            }
        });
        return back()->with('success', $free ? 'Ongkos gratis dicatat; pelanggan bisa langsung membayar.' : 'Penawaran ongkos dikirim kepada pelanggan.');
    }

    public function approveTransport(Request $request, RentalOrderUnit $unit)
    {
        abort_unless($unit->order->customer_id === $request->user()->id, 403);
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        // $request wajib di-use: pencatat riwayat memakai $request->user()->id.
        DB::transaction(function () use ($unit, $data, $request) {
            $unit = $this->lockUnitForTransport($unit);
            app(XenditReservationProtection::class)->requireNoAttempts($unit, 'transport');
            if (! $unit->transportRequired() || $unit->status === 'cancelled' || $unit->transport_approved_at || $unit->transport_quote === null || (int) $unit->transport_quote_version !== (int) $data['version']) {
                throw ValidationException::withMessages(['transport' => 'Penawaran berubah atau tidak lagi tersedia. Periksa kembali.']);
            }
            $unit->update(['transport_approved_at' => now()]);
            $unit->transportQuoteEvents()->create(['action' => 'approve', 'version' => $unit->transport_quote_version, 'amount' => (int) $unit->transport_quote, 'note' => null, 'recorded_by' => $request->user()->id]);
            // Voucher yang mencakup ongkos dihitung ulang setelah ongkos
            // disetujui, supaya potongan mengikuti tagihan yang sebenarnya.
            app(RentalVouchers::class)->redistribute($unit->order()->first());
            app(RentalNotifications::class)->adminsForUnit($unit, 'Ongkos disetujui', 'Pelanggan menyetujui ongkos unit '.$unit->product_name.'.');
        });
        return back()->with('success', 'Ongkos disetujui.');
    }

    /** Pelanggan menolak penawaran ongkos dan meminta versi baru. */
    public function rejectTransport(Request $request, RentalOrderUnit $unit)
    {
        abort_unless($unit->order->customer_id === $request->user()->id, 403);
        $data = $request->validate(['version' => ['required', 'integer', 'min:1'], 'note' => ['required', 'string', 'max:500']]);
        DB::transaction(function () use ($request, $unit, $data) {
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($unit->id);
            app(XenditReservationProtection::class)->requireNoAttempts($unit, 'transport');
            if (! $unit->transportRequired() || $unit->status === 'cancelled' || $unit->transport_approved_at || $unit->transport_quote === null || (int) $unit->transport_quote_version !== (int) $data['version']) {
                throw ValidationException::withMessages(['transport' => 'Penawaran berubah atau tidak lagi tersedia. Muat ulang halaman.']);
            }
            $unit->transportQuoteEvents()->create(['action' => 'reject', 'version' => $unit->transport_quote_version, 'amount' => (int) $unit->transport_quote, 'note' => $data['note'], 'recorded_by' => $request->user()->id]);
            $unit->update(['transport_quote' => null, 'transport_quote_note' => null, 'transport_approved_at' => null]);
            app(RentalNotifications::class)->adminsForUnit($unit, 'Ongkos ditolak pelanggan', 'Pelanggan menolak ongkos unit '.$unit->product_name.'. Alasan: '.rtrim((string) $data['note'], ' .').'.');
        }, 3);
        return back()->with('success', 'Penawaran ongkos ditolak. Admin akan mengirim penawaran baru.');
    }

    /**
     * Pelanggan membatalkan unitnya sendiri.
     *
     * Keputusan §7.7: pembatalan **tetap boleh** ketika pengerjaan sudah
     * berjalan, tetapi pelanggan menanggung bahan dan tenaga yang sudah
     * dipakai — DP tidak dikembalikan. Sebelumnya tombolnya hanya muncul pada
     * `waiting`, sehingga pelanggan yang ingin batal di tengah pengerjaan
     * berakhir di WhatsApp, dan pembatalannya dicatat sebagai permintaan
     * admin tanpa jejak tanggung jawab.
     *
     * Papan yang sudah **selesai dikerjakan** atau sudah diserahkan tidak bisa
     * dibatalkan sendiri: di titik itu seluruh biaya sudah keluar dan papan
     * mungkin sudah di tangan pelanggan. Alasannya disebut, bukan sekadar
     * "tidak bisa".
     */
    public function cancelByCustomer(Request $request, RentalOrderUnit $unit)
    {
        abort_unless($unit->order->customer_id === $request->user()->id, 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'confirmed' => ['accepted']]);
        $sedangDikerjakan = false;
        DB::transaction(function () use ($request, $unit, $data, &$sedangDikerjakan) {
            RentalProduct::lockForUpdate()->findOrFail($unit->rental_product_id);
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($unit->id);
            app(XenditReservationProtection::class)->requireNoAttempts($unit, 'cancel');

            if (! in_array($unit->status, ['pending', 'confirmed'], true)) {
                throw ValidationException::withMessages(['cancel' => 'Unit ini sudah tidak aktif, jadi tidak bisa dibatalkan lagi.']);
            }

            if (! in_array($unit->progress, ['waiting', 'production'], true)) {
                $pesan = match ($unit->progress) {
                    'ready' => 'Papan sudah selesai dikerjakan. Pembatalan di titik ini harus lewat admin, karena bahan sudah terpakai seluruhnya.',
                    'handed_over' => 'Papan sudah diserahkan. Hubungi admin untuk menyelesaikan urusan pengembalian dan pembayaran.',
                    default => 'Unit ini tidak dapat dibatalkan sendiri. Hubungi admin.',
                };

                throw ValidationException::withMessages(['cancel' => $pesan]);
            }

            $sedangDikerjakan = $unit->progress === 'production';

            // Tanggung jawab bahan dicatat di peristiwa pembatalan: itulah
            // jejak yang dibaca admin saat memutuskan pengembalian dana.
            $catatan = rtrim((string) $data['reason'], ' .').'. '
                .($sedangDikerjakan
                    ? 'Dibatalkan saat pengerjaan berjalan; DP dipakai menutup bahan dan tenaga yang sudah dipakai.'
                    : 'Dibatalkan sebelum pengerjaan dimulai.');

            $unit->cancellationEvents()->create(['action' => 'cancel', 'previous_status' => $unit->status, 'new_status' => 'cancelled', 'note' => $catatan, 'responsibility' => 'customer', 'recorded_by' => $request->user()->id]);
            $unit->update(['status_before_cancel' => $unit->status, 'status' => 'cancelled', 'cancel_code' => 'customer_request', 'cancel_reason' => $data['reason'], 'cancel_responsibility' => 'customer', 'cancelled_at' => now(), 'cancelled_by' => $request->user()->id]);

            app(RentalNotifications::class)->customerForUnit($unit, 'Unit dibatalkan', $sedangDikerjakan
                ? 'Unit '.$unit->product_name.' dibatalkan. Karena pengerjaan sudah berjalan, DP dipakai menutup bahan; sisa pembayaran di atas DP ditindaklanjuti admin.'
                : 'Unit '.$unit->product_name.' dibatalkan atas permintaanmu. Admin akan menindaklanjuti pembayaran yang sudah masuk.');
            app(RentalNotifications::class)->adminsForUnit($unit, 'Pembatalan oleh pelanggan', 'Pelanggan membatalkan unit '.$unit->product_name.'. Alasan: '.rtrim((string) $data['reason'], ' .').'. '
                .($sedangDikerjakan ? 'Pembatalan terjadi saat pengerjaan berjalan: DP menutup bahan yang sudah dipakai.' : 'Pembatalan terjadi sebelum pengerjaan dimulai.')
                .' Periksa pembayaran dan pengembalian dana.');
        }, 3);

        return back()->with('success', $sedangDikerjakan
            ? 'Unit dibatalkan. Karena pengerjaan sudah berjalan, DP dipakai menutup bahan; admin akan menghubungi soal sisa pembayaran.'
            : 'Unit dibatalkan. Bila sudah ada pembayaran, admin akan menghubungi soal pengembalian dana.');
    }

    /**
     * Pelanggan mengajukan tanggal baru (§7.3).
     *
     * Yang TIDAK dilakukan di sini: mengubah tanggal. Pengajuan hanya dicatat,
     * lalu admin memutuskan. Alasannya stok dan jadwal kerja: tanggal baru bisa
     * saja sudah terpakai papan lain, dan pelanggan tidak punya cara melihat
     * itu. Nomor pesanan tetap, DP tidak hangus, dan seluruh riwayat bertahan.
     */
    public function requestSchedule(Request $request, RentalOrderUnit $unit)
    {
        abort_unless($unit->order->customer_id === $request->user()->id, 403);
        // Tanpa tabel pengajuan (migrasi tertinggal) tidak ada tempat menyimpan.
        abort_unless(RentalUnitScheduleRequest::tersedia(), 404);

        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'event_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        // Di luar jendela pemesanan tidak masuk akal untuk diajukan: admin pun
        // tidak bisa mengonfirmasinya. Pesan galatnya menempel pada kolom
        // tanggal mulai.
        RentalAvailability::assertBookablePeriod($data['starts_on'], $data['ends_on'], 'starts_on');

        if ($data['event_on'] < $data['starts_on'] || $data['event_on'] > $data['ends_on']) {
            throw ValidationException::withMessages(['event_on' => 'Tanggal acara harus berada di antara tanggal penerimaan dan pengembalian.']);
        }

        DB::transaction(function () use ($request, $unit, $data) {
            RentalProduct::lockForUpdate()->findOrFail($unit->rental_product_id);
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($unit->id);

            if (! $unit->bolehUbahJadwal()) {
                throw ValidationException::withMessages(['jadwal' => 'Jadwal hanya bisa diajukan sebelum papan diserahkan. Untuk unit yang sudah selesai, hubungi admin.']);
            }

            if ($unit->starts_on->toDateString() === $data['starts_on']
                && $unit->event_on->toDateString() === $data['event_on']
                && $unit->ends_on->toDateString() === $data['ends_on']) {
                throw ValidationException::withMessages(['starts_on' => 'Tanggal yang diajukan sama dengan jadwal sekarang.']);
            }

            if ($unit->pendingScheduleRequest() !== null) {
                throw ValidationException::withMessages(['jadwal' => 'Sudah ada pengajuan ubah jadwal yang menunggu keputusan admin.']);
            }

            // Diperiksa di sini supaya pelanggan tahu lebih awal, dan diperiksa
            // LAGI saat admin menyetujui — stok bisa berubah di antaranya.
            $tersedia = app(RentalAvailability::class)->availableForUnit($unit, $data['starts_on'], $data['ends_on']);
            if ($tersedia < 1) {
                throw ValidationException::withMessages(['starts_on' => 'Tanggal baru itu sudah habis untuk papan ini. Pilih tanggal lain atau hubungi admin.']);
            }

            $permintaan = $unit->scheduleRequests()->create([
                'requested_starts_on' => $data['starts_on'],
                'requested_event_on' => $data['event_on'],
                'requested_ends_on' => $data['ends_on'],
                'reason' => $data['reason'],
                'status' => RentalUnitScheduleRequest::PENDING,
            ]);

            app(RentalNotifications::class)->adminsForUnit(
                $unit,
                'Pengajuan ubah jadwal',
                'Pelanggan mengajukan jadwal baru '.$permintaan->periodLabel().' untuk unit '.$unit->product_name.'. Alasan: '.rtrim((string) $data['reason'], ' .').'.'
            );
            app(RentalNotifications::class)->customerForUnit(
                $unit,
                'Pengajuan jadwal diterima',
                'Pengajuan jadwal baru '.$permintaan->periodLabel().' sudah masuk. Tanggal lama tetap berlaku sampai admin menyetujui.'
            );
        }, 3);

        return back()->with('success', 'Pengajuan ubah jadwal dikirim. Tanggal lama tetap berlaku sampai admin menyetujui.');
    }

    /**
     * Pelanggan menarik pengajuannya sendiri.
     *
     * Tanpa ini, salah ketik tanggal membuat pelanggan terkunci menunggu admin —
     * padahal pengajuan itu belum mengubah apa pun. Yang dihapus hanya baris
     * pengajuan yang masih `pending`.
     */
    public function withdrawSchedule(Request $request, RentalUnitScheduleRequest $scheduleRequest)
    {
        $unit = $scheduleRequest->unit;
        abort_unless($unit?->order?->customer_id === $request->user()->id, 403);

        DB::transaction(function () use ($scheduleRequest, $request) {
            $permintaan = RentalUnitScheduleRequest::lockForUpdate()->findOrFail($scheduleRequest->id);
            if (! $permintaan->isPending()) {
                throw ValidationException::withMessages(['jadwal' => 'Pengajuan ini sudah diputuskan, jadi tidak bisa ditarik.']);
            }

            $papan = $permintaan->unit;
            $permintaan->delete();

            if ($papan) {
                app(RentalNotifications::class)->adminsForUnit(
                    $papan,
                    'Pengajuan jadwal ditarik',
                    'Pelanggan menarik pengajuan ubah jadwal unit '.$papan->product_name.'. Tidak ada yang perlu diputuskan.'
                );
            }
        }, 3);

        return back()->with('success', 'Pengajuan ditarik. Jadwal lama tetap berlaku.');
    }

    /** Admin menyetujui pengajuan: hanya tanggal yang berubah, DP dan nomor pesanan tetap. */
    public function approveSchedule(Request $request, RentalUnitScheduleRequest $scheduleRequest)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $unit = DB::transaction(function () use ($request, $scheduleRequest, $data) {
            // Kunci produk LEBIH DULU, sama seperti `confirm()` dan
            // `requestSchedule()`: urutan kunci yang berbeda di dua jalur
            // adalah resep deadlock saat dua orang menyentuh unit yang sama.
            $produkId = $scheduleRequest->rental_order_unit_id
                ? RentalOrderUnit::whereKey($scheduleRequest->rental_order_unit_id)->value('rental_product_id')
                : null;
            if ($produkId) {
                RentalProduct::lockForUpdate()->findOrFail($produkId);
            }

            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($scheduleRequest->rental_order_unit_id);
            app(XenditReservationProtection::class)->requireNoAttempts($unit, 'jadwal');

            // Tanggal tidak boleh berpindah setelah papan diserahkan, walau
            // pengajuannya dibuat saat unit masih dikerjakan.
            if (! $unit->bolehUbahJadwal()) {
                throw ValidationException::withMessages(['jadwal' => 'Unit sudah diserahkan atau tidak lagi aktif, jadi tanggal tidak bisa diubah.']);
            }

            $permintaan = RentalUnitScheduleRequest::lockForUpdate()->findOrFail($scheduleRequest->id);
            if (! $permintaan->isPending()) {
                throw ValidationException::withMessages(['jadwal' => 'Pengajuan ini sudah diputuskan.']);
            }

            $baru = [
                'starts_on' => $permintaan->requested_starts_on->toDateString(),
                'event_on' => $permintaan->requested_event_on->toDateString(),
                'ends_on' => $permintaan->requested_ends_on->toDateString(),
            ];

            $tersedia = app(RentalAvailability::class)->availableForUnit($unit, $baru['starts_on'], $baru['ends_on']);
            if ($tersedia < 1) {
                throw ValidationException::withMessages(['jadwal' => 'Tanggal yang diajukan sudah terpakai papan lain. Tolak pengajuan ini dan minta tanggal lain.']);
            }

            $lama = $unit->starts_on->format('d/m/Y').'–'.$unit->ends_on->format('d/m/Y');
            $unit->update($baru);

            $permintaan->update([
                'status' => RentalUnitScheduleRequest::APPROVED,
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
                'decision_note' => $data['note'] ?? null,
            ]);

            $unit->progressEvents()->create([
                'progress' => $unit->progress,
                'recorded_by' => $request->user()->id,
                'note' => 'Jadwal diubah dari '.$lama.' menjadi '.$permintaan->periodLabel().'.'
                    .(! empty($data['note']) ? ' Catatan admin: '.rtrim((string) $data['note'], ' .').'.' : ''),
            ]);

            app(RentalNotifications::class)->customerForUnit(
                $unit,
                'Jadwal baru disetujui',
                'Jadwal unit '.$unit->product_name.' sekarang '.$permintaan->periodLabel().'. DP dan nomor pesanan tidak berubah.'
            );

            return $unit;
        }, 3);

        app(RentalNotifications::class)->adminsForUnit($unit, 'Jadwal unit diubah', 'Jadwal unit '.$unit->product_name.' sudah diperbarui.');

        return back()->with('success', 'Jadwal disetujui. Tanggal unit diperbarui, DP dan nomor pesanan tetap.');
    }

    /** Admin menolak pengajuan: tanggal lama tidak berubah, alasannya wajib. */
    public function rejectSchedule(Request $request, RentalUnitScheduleRequest $scheduleRequest)
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        DB::transaction(function () use ($request, $scheduleRequest, $data) {
            $permintaan = RentalUnitScheduleRequest::lockForUpdate()->findOrFail($scheduleRequest->id);
            if (! $permintaan->isPending()) {
                throw ValidationException::withMessages(['jadwal' => 'Pengajuan ini sudah diputuskan.']);
            }

            $permintaan->update([
                'status' => RentalUnitScheduleRequest::REJECTED,
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
                'decision_note' => $data['note'],
            ]);

            $unit = $permintaan->unit;
            app(RentalNotifications::class)->customerForUnit(
                $unit,
                'Pengajuan jadwal ditolak',
                'Jadwal baru '.$permintaan->periodLabel().' belum bisa dipakai. Alasan admin: '.rtrim((string) $data['note'], ' .').'. Tanggal lama tetap berlaku.'
            );
        }, 3);

        return back()->with('success', 'Pengajuan ditolak dan alasannya dikirim ke pelanggan. Tanggal lama tidak berubah.');
    }

    /** Pelanggan memperbaiki data unit sebelum pengerjaan dan sebelum ada pembayaran terverifikasi. */
    public function updateUnitDetails(Request $request, RentalOrderUnit $unit)
    {
        abort_unless($unit->order->customer_id === $request->user()->id, 403);
        $data = $request->validate([
            'recipient_name' => ['required', 'string', 'max:160'],
            'greeting' => ['required', 'string', 'max:1000'],
            'design_notes' => ['nullable', 'string', 'max:2000'],
            'delivery_address' => ['nullable', 'string', 'max:1000'],
            'return_address' => ['nullable', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($request, $unit, $data) {
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($unit->id);
            app(XenditReservationProtection::class)->requireNoAttempts($unit, 'unit');
            if ($unit->status !== 'confirmed' || $unit->progress !== 'waiting') throw ValidationException::withMessages(['unit' => 'Data unit hanya dapat diubah sebelum pengerjaan dimulai.']);
            if ($unit->verifiedNet() > 0) throw ValidationException::withMessages(['unit' => 'Data unit tidak dapat diubah setelah ada pembayaran terverifikasi. Hubungi admin.']);
            if ($unit->delivery_method === 'delivery' && empty($data['delivery_address'])) throw ValidationException::withMessages(['delivery_address' => 'Alamat pengantaran wajib diisi.']);
            if ($unit->return_method === 'collection' && empty($data['return_address'])) throw ValidationException::withMessages(['return_address' => 'Alamat pengambilan kembali wajib diisi.']);
            $changes = [];
            foreach (['recipient_name', 'greeting', 'design_notes', 'delivery_address', 'return_address'] as $field) {
                $new = $data[$field] ?? null;
                $new = $new === '' ? null : $new;
                if ($new !== $unit->{$field}) $changes[$field] = $new;
            }
            if (! $changes) return;
            $labels = ['recipient_name' => 'nama penerima', 'greeting' => 'ucapan', 'design_notes' => 'permintaan desain', 'delivery_address' => 'alamat pengantaran', 'return_address' => 'alamat pengambilan'];
            $designFields = array_intersect(array_keys($changes), ['recipient_name', 'greeting', 'design_notes']);
            if ($designFields && $unit->designApprovedForProduction()) {
                throw ValidationException::withMessages(['unit' => 'Desain sudah disetujui atau dikerjakan; perubahan nama, ucapan, atau permintaan desain harus melalui admin.']);
            }
            $unit->update($changes);
            $changed = implode(', ', array_map(fn ($field) => $labels[$field], array_keys($changes)));
            $unit->progressEvents()->create(['progress' => $unit->progress, 'recorded_by' => $request->user()->id, 'note' => 'Pelanggan memperbarui '.$changed.'.']);
            app(RentalNotifications::class)->adminsForUnit($unit, 'Data unit diperbarui pelanggan', 'Pelanggan memperbarui '.$changed.' pada unit '.$unit->product_name.'.');
        }, 3);
        return back()->with('success', 'Data unit diperbarui dan dicatat di riwayat.');
    }

    /** Isi ulang keranjang dari unit yang dibatalkan, tanpa tanggal. */
    public function reorder(Request $request, RentalOrderUnit $unit)
    {
        abort_unless($unit->order->customer_id === $request->user()->id, 403);
        if ($unit->status !== 'cancelled') throw ValidationException::withMessages(['reorder' => 'Pesan ulang hanya tersedia untuk unit yang dibatalkan.']);
        $product = RentalProduct::with(['category', 'variants'])->find($unit->rental_product_id);
        if (! $product || ! $product->is_active || ! $product->category?->is_active) {
            throw ValidationException::withMessages(['reorder' => 'Papan ini tidak lagi tersedia di katalog.']);
        }
        // Warna yang dulu dipesan dipakai lagi hanya bila masih dijual.
        $variant = $unit->rental_product_variant_id ? $product->findVariant($unit->rental_product_variant_id) : null;
        if ($product->hasVariants()) {
            if (! $variant || $variant->stock < 1) {
                throw ValidationException::withMessages(['reorder' => 'Warna '.($unit->variant_name ?: 'yang dipilih').' sudah tidak tersedia. Pilih warna lain dari katalog.']);
            }
        } elseif ($product->stock < 1) {
            throw ValidationException::withMessages(['reorder' => 'Papan ini tidak lagi tersedia di katalog.']);
        }
        $cart = $request->session()->get('rental_cart', []);
        if (count($cart) >= 50) throw ValidationException::withMessages(['reorder' => 'Keranjang maksimal 50 unit.']);
        $cart[(string) Str::uuid()] = array_filter([
            'product_id' => $product->id,
            'variant_id' => $variant?->id,
            'recipient_name' => $unit->recipient_name,
            'greeting' => $unit->greeting,
            'design_notes' => $unit->design_notes,
            'delivery_method' => $unit->delivery_method,
            'delivery_address' => $unit->delivery_address,
            'return_method' => $unit->return_method,
            'return_address' => $unit->return_address,
        ], fn ($value) => $value !== null);
        $request->session()->put('rental_cart', $cart);
        return redirect()->route('rental.checkout')->with('success', 'Unit dimasukkan lagi ke keranjang. Pilih tanggal baru sebelum mengirim.');
    }

    public function cancel(Request $request, RentalOrderUnit $unit)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'responsibility' => ['required', Rule::in(['seller', 'customer', 'other'])]]);
        DB::transaction(function () use ($unit, $data, $request) {
            RentalProduct::lockForUpdate()->findOrFail($unit->rental_product_id);
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($unit->id);
            app(XenditReservationProtection::class)->requireNoAttempts($unit, 'unit');
            if ($unit->status === 'cancelled') throw ValidationException::withMessages(['unit' => 'Unit sudah dibatalkan.']);
            // Papan yang sudah keluar jangan dihapus dari pelacakan: pembatalan
            // melepas reservasi sekaligus mengeluarkan unit dari antrean
            // pengembalian dan dari penutupan otomatis, sehingga papan yang
            // masih di tangan pelanggan tidak terpantau lagi.
            if ($unit->progress === 'handed_over') throw ValidationException::withMessages(['unit' => 'Papan sudah diserahkan. Tandai pengembalian lebih dulu sebelum membatalkan unit; pembatalan dapat dilakukan setelah unit tercatat kembali.']);
            // Keputusan §7.7: pengembalian dana tetap MANUAL, tetapi tidak boleh
            // tanpa jejak. Saat pembatalan datang dari penjual (mis. stok habis),
            // nominal terverifikasi yang harus dikembalikan dicatat di peristiwa
            // pembatalan, dan pelanggan diberi tahu bahwa uangnya akan kembali
            // lewat admin — bukan dibiarkan menebak.
            $terverifikasi = (int) $unit->verifiedNet();
            $perluKembali = $data['responsibility'] === 'seller' && $terverifikasi > 0;
            $catatan = $data['reason'];

            if ($perluKembali) {
                $catatan = rtrim((string) $data['reason'], ' .').'. Pembayaran terverifikasi Rp '
                    .number_format($terverifikasi, 0, ',', '.').' perlu dikembalikan manual oleh admin.';
            }

            $unit->cancellationEvents()->create(['action' => 'cancel', 'previous_status' => $unit->status, 'new_status' => 'cancelled', 'note' => $catatan, 'responsibility' => $data['responsibility'], 'recorded_by' => $request->user()->id]);
            $unit->update(['status_before_cancel' => $unit->status, 'cancel_code' => 'manual', 'status' => 'cancelled', 'cancel_reason' => $data['reason'], 'cancel_responsibility' => $data['responsibility'], 'cancelled_at' => now(), 'cancelled_by' => $request->user()->id]);
            app(RentalNotifications::class)->customerForUnit($unit, 'Unit dibatalkan', $perluKembali
                ? 'Unit '.$unit->product_name.' dibatalkan oleh kami. Pembayaran Rp '.number_format($terverifikasi, 0, ',', '.').' akan dikembalikan; admin akan menghubungi untuk prosesnya.'
                : 'Unit '.$unit->product_name.' dibatalkan. Lihat detail pesanan.');
        });
        return back()->with('success', 'Unit dibatalkan dan reservasi dilepas. Tindak lanjuti pembayaran dan kewajiban pengembalian jika ada — nominal yang harus dikembalikan tercatat di riwayat unit.');
    }
    public function resume(Request $request, RentalOrderUnit $unit)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        DB::transaction(function () use ($unit, $request, $data) {
            // Penghapusan profil mengunci user sebelum memeriksa unit. Pakai
            // kunci yang sama lebih dulu agar resume dan hapus tidak saling
            // melewati pemeriksaan ketika berjalan bersamaan.
            $customerId = RentalOrder::whereKey($unit->rental_order_id)->value('customer_id');
            $customer = User::withTrashed()->whereKey($customerId)->lockForUpdate()->first();
            if (! $customer || $customer->trashed() || ! $customer->is_active || $customer->role !== 'customer') {
                throw ValidationException::withMessages(['unit' => 'Unit tidak dapat dilanjutkan karena akun pelanggan tidak aktif. Pulihkan akun terlebih dahulu.']);
            }
            $product = RentalProduct::lockForUpdate()->findOrFail($unit->rental_product_id);
            $unit = RentalOrderUnit::lockForUpdate()->findOrFail($unit->id);
            app(XenditReservationProtection::class)->requireNoAttempts($unit, 'unit');
            if ($unit->status !== 'cancelled' || ! in_array($unit->status_before_cancel, ['pending', 'confirmed'], true)) {
                throw ValidationException::withMessages(['unit' => 'Unit ini tidak dapat dilanjutkan otomatis.']);
            }
            $policy = app(RentalPaymentDeadline::class);
            // Pembatalan karena tenggat pelunasan memakai toleransi H+1 pukul 12.00 WIB;
            // pembatalan lain hanya dapat dilanjutkan sampai hari penerimaan berakhir.
            $limit = $unit->cancel_code === 'payment_timeout'
                ? $policy->graceDeadline($unit)
                : \Carbon\CarbonImmutable::parse($unit->starts_on->toDateString(), 'Asia/Jakarta')->addDay()->subSecond();
            if ($unit->deposit_forfeited_at || now('Asia/Jakarta')->greaterThan($limit)) {
                throw ValidationException::withMessages(['unit' => $unit->cancel_code === 'payment_timeout'
                    ? 'Batas melanjutkan unit telah terlewati (toleransi sampai H+1 pukul 12.00 WIB).'
                    : 'Batas melanjutkan unit telah terlewati.']);
            }
            if ($unit->status_before_cancel === 'pending') {
                if (! ($unit->order->confirmation_deadline?->isFuture() ?? false)) throw ValidationException::withMessages(['unit' => 'Tenggat konfirmasi telah terlewati atau tidak tersedia.']);
                $next = 'pending';
            } else {
                if ($policy->isDue($unit) && ($unit->payableAmount() === null || $unit->verifiedNet() < $unit->payableAmount())) {
                    throw ValidationException::withMessages(['unit' => 'Pembayaran harus lunas dan terverifikasi sebelum unit dilanjutkan setelah tenggat pelunasan.']);
                }
                app(RentalAvailability::class)->assertAvailable($product, $unit);
                $next = 'confirmed';
            }
            $lateResumedAt = $unit->cancel_code === 'payment_timeout' ? now() : $unit->payment_late_resumed_at;
            $unit->cancellationEvents()->create(['action' => 'resume', 'previous_status' => 'cancelled', 'new_status' => $next, 'note' => $data['reason'], 'recorded_by' => $request->user()->id]);
            $unit->update(['status' => $next, 'payment_late_resumed_at' => $lateResumedAt, 'status_before_cancel' => null, 'cancel_code' => null, 'cancel_reason' => null, 'cancel_responsibility' => null, 'cancelled_at' => null, 'cancelled_by' => null]);
            app(RentalNotifications::class)->customerForUnit($unit, 'Unit dilanjutkan', 'Unit '.$unit->product_name.' telah dilanjutkan. Lihat detail pesanan.');
        }, 3);
        return back()->with('success', 'Unit dilanjutkan. Untuk unit terkonfirmasi, stok telah diperiksa kembali.');
    }
}
