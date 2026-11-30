{!! $deklarasi !!}
{{-- Deklarasi XML datang dari controller (`$deklarasi`), bukan ditulis di sini.
     Dua alasan:
     1. Bila urutan tag pembuka XML ditulis apa adanya di berkas `.blade.php`,
        linter PHP di editor membacanya sebagai tag pendek dan melaporkan tiga
        galat palsu ("unexpected token 'version'", "undefined constant
        'version'/'encoding'") — padahal PHP tidak pernah mem-parse berkas ini
        sebagai kode; `{!! !!}` hanya mencetak string.
     2. Harus berada di byte pertama. Komentar Blade di atas deklarasi akan
        menyisakan satu baris kosong, dan perayap menolak dokumen XML yang
        deklarasinya tidak di awal. --}}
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
