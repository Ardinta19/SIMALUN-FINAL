{{--
|--------------------------------------------------------------------------
| Galeri foto papan (halaman detail)
|--------------------------------------------------------------------------
| Satu foto besar + deretan foto kecil. Bila papan punya beberapa warna,
| foto yang terikat warna hanya tampil saat warna itu dipilih; foto umum
| (tanpa warna) selalu tampil.
|
| Tanpa JavaScript deretan foto tetap terlihat dan foto besar tetap terisi
| foto pertama yang berlaku untuk warna awal — tidak ada yang kosong.
|--------------------------------------------------------------------------
--}}
@php
    // Foto yang berlaku untuk warna awal (warna berstok pertama, sudah dipilih
    // server), lalu seluruh foto papan untuk deretan kecilnya.
    $galeriAwal = $product->photosFor($detailVariant);
    $galeriUtama = $galeriAwal->first();
    $galeriSemua = $product->images;
    $galeriUtamaUrl = $galeriUtama ? \App\Support\PublicMedia::url($galeriUtama->path) : '';
    $namaWarnaFoto = function ($photo) use ($detailVariants) {
        if (! $photo->rental_product_variant_id) return null;

        return $detailVariants->firstWhere('id', (int) $photo->rental_product_variant_id)?->name;
    };
@endphp
<div class="bk-gallery" data-bk-gallery>
    <div class="card bk-product-detail__image">
        @if($galeriUtamaUrl)
            <img class="photo" src="{{ $galeriUtamaUrl }}" alt="{{ $galeriUtama->alt ?: 'Contoh '.$product->name }}" data-bk-preview-img>
        @else
            <div class="photo placeholder" aria-hidden="true" data-bk-preview-placeholder><span class="bk-i">@include('layouts.component._icon', ['name' => 'flower-2', 'size' => 24])</span></div>
        @endif
    </div>

    @if($galeriSemua->count() > 1)
        <div class="bk-gallery__strip" role="group" aria-label="Foto {{ $product->name }}">
            @foreach($galeriSemua as $indeks => $photo)
                @php
                    $fotoUrl = \App\Support\PublicMedia::url($photo->path);
                    $fotoWarna = $namaWarnaFoto($photo);
                    $fotoAlt = $photo->alt ?: 'Contoh '.$product->name.($fotoWarna ? ' warna '.$fotoWarna : '');
                    $fotoAktif = $galeriUtama && $galeriUtama->is($photo);
                @endphp
                @if($fotoUrl)
                    <button type="button"
                            class="bk-gallery__thumb{{ $fotoAktif ? ' is-active' : '' }}"
                            data-bk-photo
                            data-photo-variant="{{ $photo->rental_product_variant_id ? (int) $photo->rental_product_variant_id : '' }}"
                            data-photo-src="{{ $fotoUrl }}"
                            data-photo-alt="{{ $fotoAlt }}"
                            aria-label="Foto {{ $indeks + 1 }}: {{ $fotoAlt }}"
                            aria-current="{{ $fotoAktif ? 'true' : 'false' }}">
                        <img src="{{ $fotoUrl }}" alt="" width="96" height="96" loading="lazy" decoding="async">
                        @if($fotoWarna)<span class="bk-gallery__tag">{{ $fotoWarna }}</span>@endif
                    </button>
                @endif
            @endforeach
        </div>
    @endif
</div>
