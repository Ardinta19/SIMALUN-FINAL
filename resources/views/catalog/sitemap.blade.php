{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
{{-- Peta situs etalase: beranda dan tiap papan yang aktif.
     `changefreq` dan `priority` tidak ditulis: Google menyatakan keduanya
     diabaikan, dan menyimpannya hanya menambah kolom yang membingungkan saat
     berkas ini diperiksa alat lain. `lastmod` tetap ada karena itulah satu-satunya
     petunjuk yang benar-benar dipakai. --}}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url>
        <loc>{{ route('welcome') }}</loc>
        @if($products->max('updated_at'))<lastmod>{{ $products->max('updated_at')->toAtomString() }}</lastmod>@endif
    </url>
@foreach($products as $product)
    <url>
        <loc>{{ route('catalog.show', $product) }}</loc>
        @if($product->updated_at)<lastmod>{{ $product->updated_at->toAtomString() }}</lastmod>@endif
    </url>
@endforeach
</urlset>
