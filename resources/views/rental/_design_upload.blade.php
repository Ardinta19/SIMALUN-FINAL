{{--
|--------------------------------------------------------------------------
| Form unggah pratinjau desain (admin)
|--------------------------------------------------------------------------
| Dipakai di dua tempat:
|   1. panel "Langkah berikutnya" — saat tombol "Mulai pengerjaan" terhalang
|      karena pelanggan belum punya pratinjau. Dulu admin harus menggulir ke
|      lipatan "Pratinjau desain" di dasar kartu, mengunggah, lalu menggulir
|      balik ke atas. Sekarang formnya ada tepat di samping alasannya.
|   2. lipatan "Pratinjau desain" — untuk mengunggah versi berikutnya setelah
|      pengerjaan berjalan.
|
| `$designPrefix` membedakan id kolom bila kedua salinan tampil di halaman yang
| sama, sehingga label `for`/`id` tetap unik.
--}}
@php
    $designPrefix = $designPrefix ?? '';
@endphp
@if($unit->status === 'confirmed' && $unit->progress === 'waiting')
    <form class="adm-stack" method="post" action="{{ route('admin.rental.design.store', $unit) }}" enctype="multipart/form-data">
        @csrf
        <div class="adm-field-grid">
            <div class="adm-field">
                <label for="{{ $designPrefix }}design-image-{{ $unit->id }}">Gambar pratinjau (JPG, PNG, WebP; maksimal 5 MB)</label>
                <input id="{{ $designPrefix }}design-image-{{ $unit->id }}" type="file" name="image" accept="image/jpeg,image/png,image/webp" required>
            </div>
            <div class="adm-field">
                <label for="{{ $designPrefix }}design-note-{{ $unit->id }}">Catatan admin</label>
                <textarea id="{{ $designPrefix }}design-note-{{ $unit->id }}" placeholder="Contoh: Versi 1 - bunga putih, pita hitam, tulisan &quot;Turut berduka cita&quot;." name="admin_note" maxlength="2000"></textarea>
            </div>
        </div>
        <div><button class="btn secondary" type="submit">Unggah pratinjau</button></div>
    </form>
@endif
