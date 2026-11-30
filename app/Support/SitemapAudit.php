<?php

namespace App\Support;

use DateTimeImmutable;
use SimpleXMLElement;

/**
 * Pemeriksa isi peta situs.
 *
 * Kenapa dipisah dari perintah artisan: seluruh aturan di sini murni atas teks
 * XML dan alamat dasar — tidak menyentuh basis data, tidak mengirim permintaan
 * jaringan. Jadi bisa diuji dengan string apa adanya, dan perintah
 * `sitemap:check` tinggal menambahkan pemeriksaan status HTTP.
 *
 * Yang diperiksa (semuanya penyebab umum "sitemap tidak bisa dibaca" dan
 * "URL tidak dapat dirayapi" di Search Console):
 *
 *  - XML terbaca dan akarnya `urlset` (namespace sitemaps.org 0.9);
 *  - setiap `<url>` punya tepat satu `<loc>` yang tidak kosong;
 *  - `<loc>` absolut (skema + host), satu host dengan alamat dasar, dan
 *    memakai HTTPS bila alamat dasarnya HTTPS;
 *  - tidak ada `<loc>` ganda;
 *  - `<lastmod>` (bila ada) berbentuk ISO 8601 yang sah.
 */
final class SitemapAudit
{
    public const NAMESPACE = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    /**
     * @return array{
     *     url: array<int, array{loc: string, lastmod: ?string}>,
     *     galat: array<int, string>,
     *     peringatan: array<int, string>
     * }
     */
    public static function periksa(string $xml, string $basis): array
    {
        $hasil = ['url' => [], 'galat' => [], 'peringatan' => []];

        $sebelumnya = libxml_use_internal_errors(true);
        $akar = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        $galatLib = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($sebelumnya);

        if ($akar === false) {
            $pesan = $galatLib === [] ? 'tidak diketahui' : trim($galatLib[0]->message);
            $hasil['galat'][] = 'XML tidak bisa dibaca: '.$pesan;

            return $hasil;
        }

        if ($akar->getName() !== 'urlset') {
            $hasil['galat'][] = 'Akar dokumen harus <urlset>, bukan <'.$akar->getName().'>.';

            return $hasil;
        }

        // Elemen di dalam sitemap memakai namespace bawaan, jadi `$akar->url`
        // tidak menemukan apa pun. Ambil lewat namespace-nya, dengan cadangan
        // untuk dokumen yang lupa menulis namespace.
        $isi = $akar->children(self::NAMESPACE);
        if (count($isi->url) === 0) {
            $isi = $akar->children();
        }

        if (count($isi->url) === 0) {
            $hasil['peringatan'][] = 'Peta situs tidak memuat satu pun <url>.';

            return $hasil;
        }

        $basisHost = parse_url($basis, PHP_URL_HOST) ?: '';
        $basisSkema = strtolower((string) parse_url($basis, PHP_URL_SCHEME));
        $terlihat = [];
        $nomor = 0;

        foreach ($isi->url as $url) {
            $nomor++;
            $anak = $url->children(self::NAMESPACE);
            if (count($anak->loc) === 0) {
                $anak = $url->children();
            }

            $loc = trim((string) ($anak->loc[0] ?? ''));
            $lastmod = trim((string) ($anak->lastmod[0] ?? ''));

            if ($loc === '') {
                $hasil['galat'][] = "URL ke-{$nomor}: <loc> kosong.";

                continue;
            }

            $bagian = parse_url($loc);
            if ($bagian === false || empty($bagian['scheme']) || empty($bagian['host'])) {
                $hasil['galat'][] = "URL ke-{$nomor}: <loc> bukan alamat absolut ({$loc}).";
            } else {
                if ($basisHost !== '' && strcasecmp($bagian['host'], $basisHost) !== 0) {
                    $hasil['galat'][] = "URL ke-{$nomor}: host {$bagian['host']} berbeda dengan alamat dasar {$basisHost}.";
                }

                $skema = strtolower((string) $bagian['scheme']);
                if ($basisSkema === 'https' && $skema !== 'https') {
                    $hasil['galat'][] = "URL ke-{$nomor}: memakai {$skema} padahal alamat dasar HTTPS.";
                }
            }

            if ($lastmod !== '' && ! self::tanggalSah($lastmod)) {
                $hasil['galat'][] = "URL ke-{$nomor}: <lastmod> tidak berbentuk ISO 8601 ({$lastmod}).";
            }

            $kunci = strtolower(rtrim($loc, '/'));
            if (isset($terlihat[$kunci])) {
                $hasil['peringatan'][] = "URL ke-{$nomor}: <loc> ganda ({$loc}).";
            }
            $terlihat[$kunci] = true;

            $hasil['url'][] = ['loc' => $loc, 'lastmod' => $lastmod === '' ? null : $lastmod];
        }

        return $hasil;
    }

    /** ISO 8601 dengan offset (`2026-11-22T13:45:00+07:00`) atau tanggal saja. */
    private static function tanggalSah(string $nilai): bool
    {
        foreach ([DATE_ATOM, 'Y-m-d'] as $format) {
            $tanggal = DateTimeImmutable::createFromFormat($format, $nilai);
            if ($tanggal !== false && $tanggal->format($format) === $nilai) {
                return true;
            }
        }

        return false;
    }
}
