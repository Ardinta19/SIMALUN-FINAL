<?php

namespace Tests\Unit;

use App\Support\WhatsApp;
use PHPUnit\Framework\TestCase;

/**
 * Nomor HP yang disimpan tanpa awalan ("81234567890") harus dibaca kembali
 * sebagai nomor yang dikenali pemiliknya ("0812 3456 7890").
 *
 * Yang dijaga di sini: satu bentuk baku untuk semua masukan (0…, 62…, +62…,
 * dengan spasi/tanda hubung), dan penolakan yang jujur untuk nomor yang tidak
 * masuk akal — bukan menebak-nebak.
 */
class WhatsAppDisplayTest extends TestCase
{
    public function test_bentuk_tersimpan_dikembalikan_ke_awalan_nol_dan_dikelompokkan(): void
    {
        $this->assertSame('0812 3456 7890', WhatsApp::display('81234567890'));
    }

    public function test_semua_bentuk_masukan_menghasilkan_tampilan_yang_sama(): void
    {
        foreach (['6281234567890', '+62 812-3456-7890', '0812 3456 7890', '0812.3456.7890'] as $masukan) {
            $this->assertSame('0812 3456 7890', WhatsApp::display($masukan), 'Masukan: '.$masukan);
        }
    }

    public function test_nomor_pendek_dikelompokkan_tanpa_sisa_kosong(): void
    {
        $this->assertSame('0812 3456 78', WhatsApp::display('0812345678'));
    }

    public function test_nomor_kosong_atau_tidak_masuk_akal_menghasilkan_kosong(): void
    {
        foreach ([null, '', '   ', 'abc', '123', '0000'] as $masukan) {
            $this->assertSame('', WhatsApp::display($masukan), 'Masukan: '.var_export($masukan, true));
        }
    }

    public function test_pemisah_dapat_diganti_tanpa_mengubah_kelompoknya(): void
    {
        $this->assertSame('0812-3456-7890', WhatsApp::display('081234567890', '-'));
        $this->assertSame('081234567890', WhatsApp::display('081234567890', ''));
    }

    public function test_tautan_wa_tetap_memakai_format_internasional(): void
    {
        $this->assertSame('https://wa.me/6281234567890', WhatsApp::link('0812 3456 7890'));
        $this->assertNull(WhatsApp::link(''));
    }
}
