<?php

namespace Tests\Unit;

use App\Support\SearchText;
use PHPUnit\Framework\TestCase;

/**
 * Koreksi salah ketik tanpa basis data.
 *
 * Batasnya penting: yang boleh dikoreksi hanya selisih satu-dua huruf pada kata
 * yang panjangnya memadai. Kata yang benar-benar berbeda harus dibiarkan, supaya
 * halaman tidak pernah menampilkan hasil yang tidak diminta.
 */
class SearchTextTest extends TestCase
{
    public function test_bentuk_baku_membuang_tanda_baca_dan_spasi_ganda(): void
    {
        $this->assertSame('papan ucapan', SearchText::normalisasi('  Papan   Ucapan!! '));
        $this->assertSame('', SearchText::normalisasi('   '));
    }

    public function test_salah_ketik_satu_huruf_dikoreksi(): void
    {
        $kandidat = ['Papan Ucapan Bunga', 'Papan Duka Cita', 'Bunga Meja'];

        $this->assertSame('Papan Ucapan Bunga', SearchText::koreksi('ucapa', $kandidat));
        $this->assertSame('Papan Duka Cita', SearchText::koreksi('dukaa', $kandidat));
    }

    public function test_kata_yang_sudah_benar_atau_terlalu_pendek_tidak_dikoreksi(): void
    {
        $kandidat = ['Papan Ucapan Bunga'];

        $this->assertNull(SearchText::koreksi('ucapan', $kandidat), 'Kata yang sudah tepat bukan salah ketik.');
        $this->assertNull(SearchText::koreksi('uc', $kandidat), 'Kata dua huruf terlalu rawan untuk dikoreksi.');
        $this->assertNull(SearchText::koreksi('zzzzzz', $kandidat), 'Kata yang jauh tidak boleh dipaksa cocok.');
    }

    public function test_cocok_menerima_potongan_kata(): void
    {
        $this->assertTrue(SearchText::cocok('ucap', 'Papan Ucapan Bunga'));
        $this->assertTrue(SearchText::cocok('papan bunga', 'Papan Ucapan Bunga'));
        $this->assertTrue(SearchText::cocok('PAPAN', 'papan ucapan bunga'));
        $this->assertFalse(SearchText::cocok('zzzz', 'Papan Ucapan Bunga'));
    }

    /**
     * Kata kunci beberapa kata diperiksa kata per kata.
     *
     * Membandingkan "papan ucapn" dengan "papan ucapan bunga" secara utuh
     * menghasilkan jarak jauh di luar toleransi, padahal hanya satu huruf yang
     * salah pada satu kata. Dulu tes ini gagal karena itu.
     */
    public function test_cocok_memeriksa_tiap_kata_kata_kunci(): void
    {
        $this->assertTrue(SearchText::cocok('papan ucapn', 'Papan Ucapan Bunga'));
        $this->assertFalse(SearchText::cocok('papan zzzz', 'Papan Ucapan Bunga'), 'Satu kata asing tetap menolak.');
    }
}
