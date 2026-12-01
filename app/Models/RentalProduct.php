<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentalProduct extends Model
{
    protected $fillable = ['rental_category_id', 'name', 'size', 'description', 'base_price', 'price_unit', 'stock', 'image_path', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];
    public function packages(): HasMany { return $this->hasMany(RentalDurationPackage::class)->orderBy("days")->orderBy("id"); }

    /** Semua varian, urut sesuai pilihan admin. */
    public function variants(): HasMany { return $this->hasMany(RentalProductVariant::class)->orderBy('sort_order')->orderBy('id'); }

    /** Varian yang boleh dipilih pelanggan. */
    public function activeVariants(): HasMany { return $this->variants()->where('is_active', true); }

    /**
     * Unit pesanan yang memakai papan ini.
     *
     * Dipakai untuk menghitung `withCount` sebelum tombol hapus dirender:
     * papan yang sudah pernah dipesan tidak boleh dihapus (FK `restrict`),
     * jadi admin harus melihat alasannya lebih dulu, bukan setelah gagal.
     */
    public function orderUnits(): HasMany { return $this->hasMany(RentalOrderUnit::class); }

    /**
     * Papan ini punya varian aktif?
     *
     * Memakai relasi yang sudah dimuat bila ada, supaya daftar katalog tidak
     * menembakkan satu kueri per kartu.
     */
    public function hasVariants(): bool
    {
        if ($this->relationLoaded('variants')) {
            return $this->variants->contains(fn (RentalProductVariant $variant) => $variant->is_active);
        }

        return $this->activeVariants()->exists();
    }

    /** Varian aktif, dimuat bila belum ada di memori. */
    public function activeVariantList()
    {
        $variants = $this->relationLoaded('variants') ? $this->variants : $this->variants()->get();

        return $variants->where('is_active', true)->values();
    }

    public function findVariant($id): ?RentalProductVariant
    {
        $id = (int) $id;
        if ($id < 1) return null;

        return $this->activeVariantList()->firstWhere('id', $id);
    }

    /**
     * Galeri foto papan, urut sesuai susunan admin.
     *
     * Foto boleh terikat ke satu warna (lihat `photosFor`). Tabel ini baru;
     * papan lama yang belum punya galeri tetap memakai `image_path`.
     */
    public function images(): HasMany
    {
        return $this->hasMany(RentalProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Foto yang berlaku untuk satu warna.
     *
     * Urutannya: foto khusus warna itu lebih dulu, lalu foto umum. Foto umum
     * sengaja tidak dibuang — satu foto rangkaian sering berlaku untuk semua
     * warna, dan menghilangkannya saat warna dipilih membuat galeri kosong.
     *
     * @return \Illuminate\Support\Collection<int, RentalProductImage>
     */
    public function photosFor(?RentalProductVariant $variant = null)
    {
        $photos = $this->relationLoaded('images') ? $this->images : $this->images()->get();
        $variantId = $variant?->getKey();

        if ($variantId === null) {
            return $photos->whereNull('rental_product_variant_id')->values();
        }

        return $photos
            ->filter(fn (RentalProductImage $photo) => $photo->rental_product_variant_id === null
                || (int) $photo->rental_product_variant_id === (int) $variantId)
            // Foto khusus warna naik ke depan, sisanya tetap urut admin.
            ->sortBy(fn (RentalProductImage $photo) => ((int) $photo->rental_product_variant_id === (int) $variantId ? 0 : 1) * 1000 + $photo->sort_order)
            ->values();
    }

    /**
     * Foto utama untuk satu warna.
     *
     * Urutan kebermaknaan: foto khusus warna itu → foto varian lama (dari
     * sebelum galeri ada) → foto umum → foto papan. Foto umum sengaja berada
     * di bawah foto varian lama supaya papan yang sudah punya foto per warna
     * tidak tiba-tiba menampilkan foto rangkaian yang sama untuk semua warna.
     */
    public function coverPath(?RentalProductVariant $variant = null): ?string
    {
        $photos = $this->photosFor($variant);
        $variantId = $variant?->getKey();

        if ($variantId !== null) {
            $khusus = $photos->first(fn (RentalProductImage $photo) => (int) $photo->rental_product_variant_id === (int) $variantId);
            if ($khusus) return $khusus->path;
            if (filled($variant->image_path)) return $variant->image_path;
        }

        $umum = $photos->first();
        if ($umum) return $umum->path;

        if ($this->hasVariants()) {
            $withPhoto = $this->activeVariantList()->first(fn (RentalProductVariant $v) => filled($v->image_path));
            if ($withPhoto) return $withPhoto->image_path;
        }

        return $this->image_path;
    }

    /** Foto yang mewakili papan pada pemilihan awal (warna pertama bila ada). */
    public function previewImagePath(): ?string
    {
        $variant = $this->hasVariants() ? $this->activeVariantList()->first() : null;

        return $this->coverPath($variant);
    }
    public function likes(): HasMany { return $this->hasMany(RentalProductLike::class); }
    public function reviews(): HasMany { return $this->hasMany(RentalProductReview::class); }
    public function category(): BelongsTo { return $this->belongsTo(RentalCategory::class, 'rental_category_id'); }
}
