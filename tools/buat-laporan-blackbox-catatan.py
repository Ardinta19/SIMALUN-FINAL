#!/usr/bin/env python3
"""Susun laporan 91 kasus berbasis catatan dari laporan lengkap yang sudah ada.

Persiapan: python -m pip install python-docx
Contoh: python tools/buat-laporan-blackbox-catatan.py --output docs/LAPORAN-BARU.docx
Tidak menimpa berkas keluaran tanpa --overwrite.
"""
import argparse
from pathlib import Path

from docx import Document

ROOT = Path(__file__).resolve().parent.parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--source', type=Path, default=ROOT / 'docs/LAPORAN-BLACKBOX-LAMPIRAN-BB.docx')
parser.add_argument('--output', type=Path, default=ROOT / 'docs/LAPORAN-BLACKBOX-CATATAN-91.docx')
parser.add_argument('--overwrite', action='store_true')
args = parser.parse_args()
if args.output.resolve() == args.source.resolve():
    raise SystemExit('Berkas sumber dan keluaran harus berbeda.')
if args.output.exists() and not args.overwrite:
    raise SystemExit('Berkas keluaran sudah ada. Gunakan --output untuk nama baru atau --overwrite untuk menimpa.')

doc = Document(args.source)

def replace_paragraph(prefix, text):
    matches = [p for p in doc.paragraphs if p.text.startswith(prefix)]
    if len(matches) != 1:
        raise ValueError(f'Paragraf tidak unik atau tidak ditemukan: {prefix!r}')
    matches[0].text = text

identity = doc.tables[0]
values = {
    'Penguji': 'Ardinata Saputra (701240133)\nM. Al-Farabi',
    'Tanggal atau periode': 'Senin, 07 Desember 2026 (tanggal disampaikan penguji; perlu dikonfirmasi)',
    'Versi atau commit yang diuji': 'Belum diberikan',
    'Lingkungan pengujian': 'Lokal, menggunakan php artisan serve (http://127.0.0.1:8000)',
    'Perangkat dan peramban': 'Laptop Windows 11; nama dan versi browser belum diberikan',
    'Database dan storage khusus uji': 'MySQL; isolasi database dan storage belum dipastikan',
}
for row in identity.rows[1:]:
    name = row.cells[0].text
    if name not in values:
        raise ValueError(f'Baris identitas tidak dikenal: {name}')
    row.cells[1].text = values.pop(name)
if values:
    raise ValueError('Identitas tidak ditemukan: ' + ', '.join(values))

replace_paragraph('Penguji menyatakan seluruh 91 kasus',
    'Penguji menyatakan seluruh 91 kasus beserta langkahnya telah dilakukan dan lulus. Hasil aktual merupakan draf dari pernyataan penguji dan hasil yang diharapkan, bukan catatan pengamatan independen. Penguji perlu memeriksa dan memperbaiki setiap rincian sesuai pelaksanaan sebenarnya serta melengkapi versi yang diuji. Tanggal 07 Desember 2026 disampaikan sebagai tanggal pengujian, tetapi berada setelah tanggal penyusunan 22 November 2026; mohon konfirmasi tanggal sebelum laporan digunakan sebagai catatan akhir.')
replace_paragraph('Simpan salinan dokumen.',
    'Simpan salinan dokumen. Lengkapi identitas yang masih kosong dan cocokkan setiap hasil dengan catatan pelaksanaan. Gunakan panduan terpadu untuk rincian kasus atau peta nomor lama.')
replace_paragraph('Nomor bukti sudah dicantumkan',
    'Screenshot tidak diwajibkan oleh format ini. Bila tersedia, catat jenis, lokasi dan tanggal bukti pendukung yang relevan; bila tidak ada, tulis tidak tersedia. Ikuti ketentuan dosen atau institusi apabila mereka mewajibkan bukti tertentu.')
replace_paragraph('Status bersumber dari pernyataan penguji.',
    'Status bersumber dari pernyataan penguji. Hasil aktual adalah draf yang harus dicocokkan dengan pelaksanaan sebenarnya. Tanggal per kasus belum dipastikan; bukti pendukung dapat dicatat bila tersedia.')

case_tables = [t for t in doc.tables if len(t.columns) == 6 and t.cell(0, 0).text == 'ID']
if len(case_tables) != 9:
    raise ValueError('Laporan sumber harus memuat 9 tabel kasus.')
case_tables_ids = []
for t in case_tables:
    t.cell(0, 5).text = 'Catatan bukti (opsional)'
    for run in t.cell(0, 5).paragraphs[0].runs:
        run.bold = True
    for row in t.rows[1:]:
        case_id = row.cells[0].text
        case_tables_ids.append(case_id)
        if row.cells[5].text != 'Lampiran-' + case_id.replace('-', ''):
            raise ValueError('ID bukti sumber tidak sesuai: ' + case_id)
        row.cells[5].text = 'Belum dicatat'
        date_paragraphs = [p for p in row.cells[4].paragraphs if p.text == 'Tanggal: Belum diisi']
        if len(date_paragraphs) != 1:
            raise ValueError('Tanggal kasus sumber tidak ditemukan: ' + case_id)
        date_paragraphs[0].text = 'Tanggal kasus: Belum dipastikan'
if case_tables_ids != [f'BB-{n:02}' for n in range(1, 92)]:
    raise ValueError('Kasus sumber harus BB-01 sampai BB-91 secara berurutan.')

# Hapus hanya bagian lampiran screenshot, bukan hasil kasus atau rujukan.
start = next((p for p in doc.paragraphs if p.text == '8. Lampiran bukti'), None)
end = next((p for p in doc.paragraphs if p.text == '9. Rujukan'), None)
if start is None or end is None:
    raise ValueError('Batas bagian lampiran tidak ditemukan.')
node = start._p.getnext()
while node is not None and node is not end._p:
    next_node = node.getnext()
    node.getparent().remove(node)
    node = next_node
if node is None:
    raise ValueError('Bagian rujukan tidak mengikuti lampiran.')
start.text = '8. Catatan bukti pendukung'
for text in [
    'Laporan ini menggunakan catatan hasil sebagai dokumentasi utama dan tidak mewajibkan screenshot pada setiap kasus. Bukti pendukung dicantumkan jika tersedia dan relevan, dengan ID kasus, tanggal, jenis bukti dan lokasi atau keterangannya. Ketentuan dosen atau institusi tetap berlaku.',
    'Contoh bukti yang dapat digunakan sesuai kasus: catatan penguji, email uji yang disensor, audit aktivitas, ekspor yang relevan, atau keluaran terminal dan log. Jangan menganggap suatu bukti membuktikan hal yang tidak ditunjukkannya. Catatan penguji sendiri tidak setara dengan bukti independen.',
    'Untuk kasus bersyarat, catat kondisi yang dipenuhi. Untuk waktu pembaruan dan proses otomatis, catat metode pengukuran atau hasil pelaksanaan bila memang tersedia. Daftar tugas scheduler saja tidak membuktikan runner berjalan. Jika bukti tidak tersedia, nyatakan demikian dan jelaskan keterbatasannya.',
    'Jika riwayat atau gambar telah hilang setelah pembersihan, tulis bukti tidak tersedia; jangan membuat bukti baru seolah-olah berasal dari pelaksanaan sebelumnya. Uji ulang hanya jika aman, menggunakan data dan lingkungan terisolasi, dan catat sebagai putaran baru dengan tanggal sebenarnya.',
    'Hilangkan informasi pribadi, kata sandi, token, tautan privat, dan informasi pembayaran dari bukti. Jangan menjalankan tindakan destruktif, refund, penghapusan akun, atau scheduler pada data yang tidak terisolasi.',
]:
    p = end.insert_paragraph_before(text)
    p.style = doc.styles['Normal']

doc.core_properties.title = 'Laporan Pengujian Black-Box Berkah Kreatif - Catatan 91 Kasus'
doc.core_properties.subject = 'Laporan lengkap berbasis catatan pengujian dan bukti pendukung opsional'
doc.core_properties.author = ''
args.output.parent.mkdir(parents=True, exist_ok=True)
doc.save(args.output)
print(f'Dibuat: {args.output} ({len(case_tables_ids)} kasus, {len(case_tables)} tabel kelompok)')
