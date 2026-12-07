#!/usr/bin/env python3
"""Buat templat Word dari panduan terpadu. Jangan jalankan pada laporan yang sudah diisi.

Persiapan: python -m pip install python-docx
Contoh: python tools/buat-laporan-blackbox.py --output docs/FORMULIR-BARU.docx
Berkas yang sudah ada tidak ditimpa tanpa opsi --overwrite.
"""
from pathlib import Path
import argparse
import re

from docx import Document
from docx.enum.table import WD_CELL_VERTICAL_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

ROOT = Path(__file__).resolve().parent.parent
SOURCE = ROOT / 'docs/PANDUAN-BLACKBOX.md'
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--output', type=Path, default=ROOT / 'docs/FORMULIR-HASIL-BLACKBOX.docx')
parser.add_argument('--overwrite', action='store_true', help='Izinkan menimpa berkas keluaran yang sudah ada')
args = parser.parse_args()
OUTPUT = args.output
if OUTPUT.exists() and not args.overwrite:
    raise SystemExit('Berkas keluaran sudah ada. Gunakan --output untuk berkas baru atau --overwrite untuk menimpa.')
source = SOURCE.read_text(encoding='utf-8')
case_pattern = re.compile(r'^#### BB-(\d\d) — ([^\n]+)\n(.*?)(?=^<a id="bb-\d\d"></a>|^### Kelompok |^## F\. )', re.M | re.S)
case_matches = list(case_pattern.finditer(source))
if [int(match.group(1)) for match in case_matches] != list(range(1, 92)):
    raise ValueError('Kasus harus berurutan dari BB-01 hingga BB-91.')

def clean(text):
    text = re.sub(r'\*\*|`', '', text)
    text = text.replace('→', ' ke ').replace('·', ',').replace('–', '-').replace('—', '-')
    text = text.replace('≤', 'maksimal ').replace('…', '...')
    text = re.sub(r'\s+', ' ', text).strip()
    text = re.sub(r'\s+([,.;:!?])', r'\1', text)
    return text.replace('?.', '?')

def field(body, name, stop):
    pattern = r'\*\*' + name + r':\*\*\s*(.*?)' + stop
    m = re.search(pattern, body, re.S | re.M)
    if not m:
        raise ValueError('Bagian tidak ditemukan: ' + name)
    return clean(m.group(1))

cases = []
for m in case_matches:
    number, title, body = m.groups()
    role = field(body, 'Peran dan laman', r'(?=\n\s*\*\*Prasyarat:)')
    prereq = field(body, 'Prasyarat', r'(?=\n\s*1\. )')
    raw_steps = re.search(r'(?ms)^1\. .*?(?=^\*\*(?:Output diharapkan|Hasil yang diharapkan):\*\*)', body)
    if not raw_steps:
        raise ValueError('Langkah tidak ditemukan di BB-' + number)
    steps = re.findall(r'(?ms)^(\d+)\.\s+(.*?)(?=^\d+\.\s+|\Z)', raw_steps.group())
    if [int(n) for n, _ in steps] != list(range(1, len(steps) + 1)):
        raise ValueError('Nomor langkah tidak berurutan di BB-' + number)
    expected = field(body, r'(?:Output diharapkan|Hasil yang diharapkan)', r'(?=\n\s*\*\*(?:Yang dicatat|Hasil aktual):)')
    notes = re.search(r'\*\*Yang dicatat:\*\*\s*(.*?)(?=\n\s*\*\*Hasil aktual:)', body, re.S)
    cases.append(dict(number=number, title=clean(title), role=role, prereq=prereq,
                      steps=[clean(step) for _, step in steps], expected=expected,
                      notes=clean(notes.group(1)) if notes else ''))

ranges = [
    (1, 11, 'Akun dan akses masuk'),
    (12, 28, 'Alur utama pelanggan sampai selesai'),
    (29, 43, 'Katalog dan data penawaran admin'),
    (44, 52, 'Profil dan alamat'),
    (53, 64, 'Perubahan unit, desain, jadwal, pembatalan dan pengembalian'),
    (65, 75, 'Pembayaran, pengembalian dana dan buku kas'),
    (76, 85, 'Suka, privasi, notifikasi dan audit'),
    (86, 87, 'Tampilan dan navigasi'),
    (88, 91, 'Pemeriksaan teknis bersama pengelola'),
]

doc = Document()
section = doc.sections[0]
section.page_width, section.page_height = Cm(21), Cm(29.7)
section.top_margin = section.bottom_margin = Cm(2.5)
section.left_margin = section.right_margin = Cm(2.5)
section.header_distance = section.footer_distance = Cm(1.25)
styles = doc.styles

def configure_style(style, size, bold=False):
    style.font.name = 'Times New Roman'
    style.font.size = Pt(size)
    style.font.bold = bold
    style.font.color.rgb = RGBColor(0, 0, 0)
    rpr = style.element.get_or_add_rPr()
    fonts = rpr.rFonts
    if fonts is None:
        fonts = OxmlElement('w:rFonts')
        rpr.insert(0, fonts)
    for attr in ('asciiTheme', 'hAnsiTheme', 'eastAsiaTheme', 'cstheme'):
        fonts.attrib.pop(qn('w:' + attr), None)
    for attr in ('ascii', 'hAnsi', 'eastAsia', 'cs'):
        fonts.set(qn('w:' + attr), 'Times New Roman')
    size_cs = rpr.find(qn('w:szCs'))
    if size_cs is None:
        size_cs = OxmlElement('w:szCs')
        rpr.append(size_cs)
    size_cs.set(qn('w:val'), str(size * 2))
    style.paragraph_format.space_before = Pt(0)
    style.paragraph_format.space_after = Pt(4)
    style.paragraph_format.line_spacing = 1.15

configure_style(styles['Normal'], 12)
for name in ('Title', 'Heading 1', 'Heading 2', 'Heading 3'):
    configure_style(styles[name], 14, True)
    styles[name].paragraph_format.keep_with_next = True
for name in ('Header', 'Footer'):
    configure_style(styles[name], 12)

# Halaman diperbarui otomatis saat dokumen dibuka dalam Word.
settings = doc.settings.element
update = OxmlElement('w:updateFields')
update.set(qn('w:val'), 'true')
settings.append(update)
footer = section.footer.paragraphs[0]
footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
footer.add_run('Halaman ')
field_page = OxmlElement('w:fldSimple')
field_page.set(qn('w:instr'), 'PAGE')
footer._p.append(field_page)

def para(text='', bold_label=None, style=None):
    p = doc.add_paragraph(style=style)
    if bold_label:
        p.add_run(bold_label + ': ').bold = True
    p.add_run(text)
    return p

def heading(text, level=1):
    return doc.add_heading(text, level=level)

def page_break():
    doc.add_page_break()

def add_table(headers, rows, widths=None):
    table = doc.add_table(rows=1, cols=len(headers))
    table.style = 'Table Grid'
    table.autofit = widths is None
    for i, text in enumerate(headers):
        table.rows[0].cells[i].text = text
        for run in table.rows[0].cells[i].paragraphs[0].runs:
            run.bold = True
    trpr = table.rows[0]._tr.get_or_add_trPr()
    repeat = OxmlElement('w:tblHeader')
    repeat.set(qn('w:val'), 'true')
    trpr.append(repeat)
    for row in rows:
        cells = table.add_row().cells
        for i, text in enumerate(row):
            cells[i].text = text
            cells[i].vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
    if widths:
        for column, width in zip(table.columns, widths):
            column.width = Cm(width)
        for row in table.rows:
            for cell, width in zip(row.cells, widths):
                cell.width = Cm(width)
    return table

p = doc.add_paragraph(style='Title')
p.alignment = WD_ALIGN_PARAGRAPH.CENTER
p.add_run('FORMULIR HASIL PENGUJIAN BLACK-BOX')
p = doc.add_paragraph(style='Title')
p.alignment = WD_ALIGN_PARAGRAPH.CENTER
p.add_run('SISTEM PENYEWAAN PAPAN BUNGA BERKAH KREATIF')
para('Dokumen kerja untuk mencatat pelaksanaan, hasil, dan bukti pengujian.')
heading('Identitas pengujian')
add_table(['Keterangan', 'Isi'], [
    ('Nama penguji', 'Belum diisi'),
    ('Tanggal atau periode pengujian', 'Belum diisi'),
    ('Versi atau commit aplikasi', 'Belum diisi'),
    ('Lingkungan dan lokasi pengujian', 'Belum diisi'),
    ('Perangkat dan peramban', 'Belum diisi'),
    ('Basis data dan penyimpanan khusus uji', 'Belum dipastikan'),
], [6, 10])
heading('Tujuan dan ruang lingkup')
para('Formulir ini digunakan untuk menguji fungsi aplikasi Berkah Kreatif melalui tindakan pengguna dan mencatat hasil yang benar-benar terlihat. Pengujian mencakup akun, katalog, pemesanan, pembayaran, jadwal, privasi, serta beberapa pemeriksaan teknis. Dokumen ini bukan sertifikat keamanan atau persetujuan untuk melakukan deployment.')
para('Seluruh kasus disusun dari panduan black-box terpadu pada branch ini. Hasil yang diharapkan merupakan acuan, bukan bukti bahwa pengujian telah berhasil. Terdapat 91 kasus; semuanya dimulai dengan status belum diuji.')
heading('Cara menggunakan formulir')
for n, text in enumerate([
    'Simpan salinan dokumen sebelum mulai mengisi. Kerjakan kasus sesuai kebutuhan dan baca prasyaratnya terlebih dahulu.',
    'Ikuti langkah yang tersedia, lalu tuliskan hasil yang benar-benar terjadi pada kolom Hasil aktual. Jika sebuah kasus memiliki beberapa bagian, catat hasil masing-masing bagian.',
    'Ganti status Belum diuji dengan Lulus, Gagal, atau Terhalang sesuai hasil. Lulus hanya jika semua bagian sesuai; Gagal jika ada bagian yang tidak sesuai; Terhalang jika prasyarat atau sarana belum tersedia. Jika belum selesai tanpa halangan atau kegagalan, biarkan Belum diuji.',
    'Klik ruang bukti pada kasus yang sesuai, hapus teks petunjuk di dalamnya, lalu tempel tangkapan layar dengan Ctrl+V atau melalui menu Sisipkan Gambar di Word. Beri keterangan singkat tentang bagian yang ditunjukkan. Tambahkan gambar atau halaman bila satu bukti belum cukup. Untuk pemeriksaan teknis, gunakan bukti yang relevan dan telah disensor; tidak semua kasus dapat dibuktikan hanya dengan satu tangkapan layar.',
    'Pindahkan status setiap kasus ke tabel rekap, kemudian hitung jumlahnya. Jika terjadi kegagalan atau hambatan, tuliskan penyebab yang diketahui dan tindak lanjut tanpa menebak.',
], 1):
    para(f'{n}. {text}')
heading('Keamanan dan persiapan')
para('Gunakan akun, basis data, penyimpanan, notifikasi, dan data kas khusus uji. Jangan melakukan transfer atau pengembalian uang sungguhan. Pendaftaran, perubahan data, pembatalan, verifikasi pembayaran, dan penjadwal dapat mengubah data. Jangan menjalankan penjadwal pada lingkungan yang belum dipastikan terisolasi.')
para('Gunakan data fiktif. Sebelum menyimpan atau membagikan bukti, sensor kata sandi, kunci, token, tautan privat, nomor telepon, alamat, data pelanggan, dan informasi pembayaran. Jangan menyertakan isi berkas konfigurasi atau log yang mengandung rahasia.')
para('Penguji menggunakan akun pelanggan A dan B, admin, serta sesi tamu yang terpisah. P1 dan P2 adalah pesanan uji; P3 sampai P13 digunakan untuk skenario yang memerlukan pesanan atau unit terpisah. Ikuti prasyarat pada setiap kasus. Untuk prosedur lengkap dan peta nomor lama, lihat panduan black-box terpadu.')
heading('Keterangan pelaksanaan')
para('Login Google pernah dilaporkan berhasil dan email pemulihan pernah diterima. Kedua laporan tersebut belum membuktikan seluruh langkah terkait. Formulir ini tidak mengisi hasil berdasarkan laporan tersebut.')

page_break()
heading('Daftar kelompok pengujian')
add_table(['Kelompok', 'Nomor kasus'], [(name, f'BB-{first:02} sampai BB-{last:02}') for first, last, name in ranges], [12, 4])
para('Kasus disusun berurutan. Beberapa kasus membutuhkan pesanan atau kondisi yang disiapkan terlebih dahulu; baca prasyarat sebelum menjalankannya.')

for case in cases:
    number = int(case['number'])
    group = next(x for x in ranges if x[0] <= number <= x[1])
    page_break()
    if number == group[0]:
        heading('Kelompok ' + str(ranges.index(group) + 1) + '. ' + group[2])
    heading('BB-' + case['number'] + '. ' + case['title'], level=2)
    para(case['role'], 'Peran dan halaman')
    para(case['prereq'], 'Prasyarat')
    para('Langkah pengujian', style='Normal').runs[0].bold = True
    for index, step in enumerate(case['steps'], 1):
        p = para(f'{index}. {step}')
        p.paragraph_format.left_indent = Cm(0.35)
        p.paragraph_format.first_line_indent = Cm(-0.35)
    para(case['expected'], 'Hasil yang diharapkan')
    if case['notes']:
        para(case['notes'], 'Hal yang perlu dicatat')
    table = add_table(['Pencatatan', 'Hasil'], [
        ('Tanggal dan waktu', 'Belum diisi'),
        ('Hasil aktual', 'Belum diisi'),
        ('Status', 'Belum diuji'),
        ('Keterangan bukti atau kendala', 'Belum diisi'),
    ], [5, 11])
    para('Bukti pengujian', style='Normal').runs[0].bold = True
    evidence = doc.add_table(rows=1, cols=1)
    evidence.style = 'Table Grid'
    row = evidence.rows[0]
    row.height = Cm(2)
    row.cells[0].text = 'Tempel tangkapan layar atau bukti yang telah disensor di sini. Tambahkan ruang jika diperlukan.'
    row.cells[0].vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER

page_break()
heading('Rekapitulasi hasil pengujian')
para('Isi status berdasarkan hasil pada masing-masing kasus. Kolom keterangan dapat digunakan untuk nomor bukti, kendala, atau tindak lanjut singkat.')
for index, (first, last, name) in enumerate(ranges, 1):
    heading(f'Kelompok {index}. {name}', level=2)
    rows = [('BB-' + c['number'], c['title'], 'Belum diuji', '') for c in cases[first-1:last]]
    add_table(['Nomor', 'Kasus', 'Status', 'Keterangan'], rows, [2, 7, 3, 4])
    para('')
heading('Ringkasan akhir')
add_table(['Status', 'Jumlah kasus'], [('Lulus', 'Belum dihitung'), ('Gagal', 'Belum dihitung'), ('Terhalang', 'Belum dihitung'), ('Belum diuji', 'Belum dihitung'), ('Jumlah seluruh kasus', '91')], [8, 8])
para('Kesimpulan pengujian: Belum diisi')
para('Temuan dan tindak lanjut: Belum diisi')
para('Nama dan tanggal penyusun: Belum diisi')

doc.core_properties.title = 'Formulir Hasil Pengujian Black-Box Berkah Kreatif'
doc.core_properties.subject = 'Templat pencatatan 91 kasus pengujian'
doc.core_properties.author = ''
doc.save(OUTPUT)
print(f'Dibuat: {OUTPUT} ({len(cases)} kasus)')
