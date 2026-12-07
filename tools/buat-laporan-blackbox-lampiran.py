#!/usr/bin/env python3
"""Menyusun formulir tabel dari panduan terpadu, tanpa menimpa berkas yang sudah diisi.

Persiapan: python -m pip install python-docx
Contoh: python tools/buat-laporan-blackbox-tabel.py --output docs/LAPORAN-BARU.docx
"""
import argparse
import re
from pathlib import Path
from peta_bukti_blackbox import BUKTI
from hasil_aktual_blackbox import HASIL_AKTUAL

from docx import Document
from docx.enum.section import WD_ORIENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.opc.constants import RELATIONSHIP_TYPE
from docx.shared import Cm, Pt, RGBColor

ROOT = Path(__file__).resolve().parent.parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--output', type=Path, help='Lokasi dokumen keluaran')
parser.add_argument('--ringkas', action='store_true', help='Pilih 30 kasus inti tanpa mengubah ID dan rincian kasus asal')
parser.add_argument('--overwrite', action='store_true')
args = parser.parse_args()
if args.output is None:
    name = 'LAPORAN-BLACKBOX-INTI.docx' if args.ringkas else 'LAPORAN-BLACKBOX-LAMPIRAN-BB.docx'
    args.output = ROOT / 'docs' / name
if args.output.exists() and not args.overwrite:
    raise SystemExit('Berkas keluaran sudah ada. Gunakan --output untuk nama baru atau --overwrite untuk menimpa.')
source = (ROOT / 'docs/PANDUAN-BLACKBOX.md').read_text(encoding='utf-8')
pattern = re.compile(r'^#### BB-(\d\d) — ([^\n]+)\n(.*?)(?=^<a id="bb-\d\d"></a>|^### Kelompok |^## F\. )', re.M | re.S)
matches = list(pattern.finditer(source))
if set(BUKTI) != set(range(1, 92)) or set(HASIL_AKTUAL) != set(range(1, 92)):
    raise ValueError('Peta bukti dan hasil harus memuat seluruh kasus BB-01 hingga BB-91.')
if [int(m.group(1)) for m in matches] != list(range(1, 92)):
    raise ValueError('Panduan harus memuat BB-01 hingga BB-91 secara berurutan.')

def clean(text):
    text = re.sub(r'\*\*|`', '', text)
    text = text.replace('→', ' ke ').replace('·', ',').replace('–', '-').replace('—', '-')
    text = text.replace('≤', 'maksimal ').replace('…', '...')
    text = re.sub(r'\s+', ' ', text).strip()
    text = re.sub(r'\s+([,.;:!?])', r'\1', text)
    return text.replace('?.', '?')

def field(body, label, stop):
    m = re.search(r'\*\*' + label + r':\*\*\s*(.*?)' + stop, body, re.M | re.S)
    if not m:
        raise ValueError('Bagian tidak ditemukan: ' + label)
    return clean(m.group(1))

cases = []
for m in matches:
    number, title, body = m.groups()
    steps_part = re.search(r'(?ms)^1\. .*?(?=^\*\*(?:Output diharapkan|Hasil yang diharapkan):\*\*)', body)
    if not steps_part:
        raise ValueError('Langkah tidak ditemukan: BB-' + number)
    steps = re.findall(r'(?ms)^(\d+)\.\s+(.*?)(?=^\d+\.\s+|\Z)', steps_part.group())
    if [int(n) for n, _ in steps] != list(range(1, len(steps) + 1)):
        raise ValueError('Langkah tidak berurutan: BB-' + number)
    notes = re.search(r'\*\*Yang dicatat:\*\*\s*(.*?)(?=\n\s*\*\*Hasil aktual:)', body, re.S)
    cases.append({
        'id': 'BB-' + number, 'title': clean(title),
        'role': field(body, 'Peran dan laman', r'(?=\n\s*\*\*Prasyarat:)'),
        'prereq': field(body, 'Prasyarat', r'(?=\n\s*1\. )'),
        'steps': [clean(text) for _, text in steps],
        'expected': field(body, r'(?:Output diharapkan|Hasil yang diharapkan)', r'(?=\n\s*\*\*(?:Yang dicatat|Hasil aktual):)'),
        'notes': clean(notes.group(1)) if notes else '',
    })

groups = [
    (1, 11, 'Akun dan akses masuk'), (12, 28, 'Alur utama pelanggan sampai selesai'),
    (29, 43, 'Katalog dan data penawaran admin'), (44, 52, 'Profil dan alamat'),
    (53, 64, 'Perubahan unit, desain, jadwal, pembatalan dan pengembalian'),
    (65, 75, 'Pembayaran, pengembalian dana dan buku kas'),
    (76, 85, 'Suka, privasi, notifikasi dan audit'), (86, 87, 'Tampilan dan navigasi'),
    (88, 91, 'Pemeriksaan teknis bersama pengelola'),
]

# Pilihan alur utama, validasi kritis, pengelolaan katalog dan pembatalan.
# Nomor tetap mengacu pada panduan dan laporan lengkap, bukan nomor baru.
INTI = {1, 3, 4, 7, 12, 14, 15, 16, 17, 19, 20, 22, 23, 24, 25, 26,
        27, 28, 29, 31, 32, 34, 43, 53, 57, 60, 65, 66, 72, 84}
if args.ringkas:
    if len(INTI) != 30:
        raise ValueError('Pilihan inti harus memuat 30 kasus unik.')
    cases = [case for case in cases if int(case['id'][3:]) in INTI]
    groups = [(first, last, name) for first, last, name in groups
              if any(first <= int(case['id'][3:]) <= last for case in cases)]

def cases_in_group(first, last):
    return [case for case in cases if first <= int(case['id'][3:]) <= last]

count = len(cases)
doc = Document()
sec = doc.sections[0]
sec.orientation = WD_ORIENT.LANDSCAPE
sec.page_width, sec.page_height = Cm(29.7), Cm(21)
sec.top_margin = sec.bottom_margin = Cm(2)
sec.left_margin = sec.right_margin = Cm(2)
sec.header_distance = sec.footer_distance = Cm(1)

def set_style(name, size, bold=False):
    style = doc.styles[name]
    style.font.name, style.font.size, style.font.bold = 'Times New Roman', Pt(size), bold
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
    cs = rpr.find(qn('w:szCs'))
    if cs is None:
        cs = OxmlElement('w:szCs')
        rpr.append(cs)
    cs.set(qn('w:val'), str(size * 2))
    style.paragraph_format.space_before = Pt(0)
    style.paragraph_format.space_after = Pt(3)
    style.paragraph_format.line_spacing = 1.0
    if name.startswith('Heading'):
        style.paragraph_format.keep_with_next = True

for name in ('Normal', 'Header', 'Footer'):
    set_style(name, 12)
for name in ('Title', 'Heading 1', 'Heading 2', 'Heading 3'):
    set_style(name, 14, True)
update = OxmlElement('w:updateFields')
update.set(qn('w:val'), 'true')
doc.settings.element.append(update)
footer = sec.footer.paragraphs[0]
footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
footer.add_run('Halaman ')
page_field = OxmlElement('w:fldSimple')
page_field.set(qn('w:instr'), 'PAGE')
footer._p.append(page_field)

def para(text=''):
    return doc.add_paragraph(text)

def add_url(paragraph, url):
    relationship = paragraph.part.relate_to(url, RELATIONSHIP_TYPE.HYPERLINK, is_external=True)
    link = OxmlElement('w:hyperlink')
    link.set(qn('r:id'), relationship)
    run = OxmlElement('w:r')
    props = OxmlElement('w:rPr')
    fonts = OxmlElement('w:rFonts')
    for attr in ('ascii', 'hAnsi', 'eastAsia', 'cs'):
        fonts.set(qn('w:' + attr), 'Times New Roman')
    props.append(fonts)
    for attr in ('sz', 'szCs'):
        size = OxmlElement('w:' + attr)
        size.set(qn('w:val'), '24')
        props.append(size)
    color = OxmlElement('w:color')
    color.set(qn('w:val'), '0000FF')
    props.append(color)
    underline = OxmlElement('w:u')
    underline.set(qn('w:val'), 'single')
    props.append(underline)
    run.append(props)
    text = OxmlElement('w:t')
    text.text = url
    run.append(text)
    link.append(run)
    paragraph._p.append(link)

def heading(text, level=1):
    return doc.add_heading(text, level=level)

def table(headers, widths):
    t = doc.add_table(rows=1, cols=len(headers))
    t.style = 'Table Grid'
    t.autofit = False
    for col, width in zip(t.columns, widths):
        col.width = Cm(width)
    for cell, width, value in zip(t.rows[0].cells, widths, headers):
        cell.width = Cm(width)
        cell.text = value
        for run in cell.paragraphs[0].runs:
            run.bold = True
    trpr = t.rows[0]._tr.get_or_add_trPr()
    repeat = OxmlElement('w:tblHeader')
    repeat.set(qn('w:val'), 'true')
    trpr.append(repeat)
    return t

def add_row(t, values, widths):
    cells = t.add_row().cells
    for cell, value, width in zip(cells, values, widths):
        cell.width = Cm(width)
        cell.text = value
    return cells

def paragraph_breaks(cell, texts):
    cell.text = ''
    for i, text in enumerate(texts):
        p = cell.paragraphs[0] if i == 0 else cell.add_paragraph()
        p.add_run(text)

p = doc.add_paragraph(style='Title')
p.alignment = WD_ALIGN_PARAGRAPH.CENTER
p.add_run('LAPORAN PENGUJIAN BLACK-BOX' + (' FUNGSI INTI' if args.ringkas else ''))
p = doc.add_paragraph(style='Title')
p.alignment = WD_ALIGN_PARAGRAPH.CENTER
p.add_run('SISTEM PENYEWAAN PAPAN BUNGA BERKAH KREATIF')
para('Formulir pelaksanaan dan hasil pengujian')
heading('1. Identitas pengujian')
widths = [8, 17.7]
t = table(['Keterangan', 'Isi'], widths)
for row in [('Penguji', 'Belum diisi'), ('Tanggal atau periode', 'Belum diisi'),
            ('Versi atau commit yang diuji', 'Belum diisi'), ('Lingkungan pengujian', 'Belum diisi'),
            ('Perangkat dan peramban', 'Belum diisi'), ('Database dan storage khusus uji', 'Belum dipastikan')]:
    add_row(t, row, widths)
heading('2. Tujuan dan ruang lingkup')
para(f'Pengujian dilakukan untuk mencatat perilaku sistem penyewaan papan bunga Berkah Kreatif berdasarkan masukan dan tindakan pengguna. Formulir ini berisi {count} kasus yang dikelompokkan menurut fungsi. Langkah dan hasil yang diharapkan disusun dari panduan sistem saat ini; keduanya bukan bukti bahwa pengujian telah berhasil.')
if args.ringkas:
    para('Laporan ini memilih 30 dari 91 kasus berdasarkan alur utama pelanggan dan admin serta validasi yang penting. ID asal dipertahankan sehingga nomor tidak berurutan. Rincian kasus yang dipilih tidak digabung atau disingkat; peran, prasyarat, langkah, hasil harapan, catatan, draf hasil aktual dan petunjuk bukti tetap mengikuti laporan lengkap.')
    para('Sebanyak 61 kasus lain tidak dicantumkan dalam laporan ringkas dan tidak termasuk rekap atau kesimpulan laporan ini. Lihat docs/LAPORAN-BLACKBOX-LAMPIRAN-BB.docx dan docs/PANDUAN-BLACKBOX.md untuk seluruh 91 kasus, termasuk pemeriksaan teknis, scheduler, privasi lanjutan, profil, kas dan skenario alternatif yang tidak dipilih. Laporan inti tidak menggantikan cakupan pengujian lengkap.')
    para('ID yang tidak dimuat dalam laporan ringkas: ' + ', '.join(f'BB-{n:02}' for n in range(1, 92) if n not in INTI) + '.')
para('Dokumen ini merupakan templat kerja yang diadaptasi dari prinsip dokumentasi pengujian, bukan pernyataan kepatuhan atau sertifikasi terhadap suatu standar. Pengujian keamanan mendalam, beban, backup dan pemulihan, serta kesiapan deployment membutuhkan pengujian tersendiri.')
para('Penguji menyatakan seluruh 91 kasus beserta langkahnya telah dilakukan dan lulus. Redaksi hasil aktual berikut merupakan draf berdasarkan pernyataan tersebut dan hasil yang diharapkan, bukan catatan pengamatan independen. Penguji perlu mencocokkan setiap rincian dengan pelaksanaan dan bukti, mengubahnya bila berbeda, serta melengkapi tanggal dan versi yang diuji.')
heading('3. Petunjuk pengisian dan keselamatan')
for text in [
    'Simpan salinan dokumen. Isi identitas, lalu kerjakan setiap kasus sesuai prasyarat dan langkah. Gunakan panduan terpadu jika membutuhkan petunjuk lebih rinci atau peta nomor lama.',
    'Status Lulus diisi berdasarkan pernyataan penguji. Hasil aktual adalah draf berbahasa penguji yang disusun dari hasil yang diharapkan, bukan pengamatan langsung penyusun. Cocokkan setiap kalimat dengan hasil sebenarnya dan ubah bila berbeda; lengkapi tanggal pelaksanaan.',
    'Lulus berarti seluruh pemeriksaan sesuai. Gagal berarti ada hasil yang berbeda. Terhalang berarti prasyarat atau sarana tidak tersedia. Gunakan Belum diuji jika belum dijalankan atau belum selesai tanpa kegagalan maupun hambatan.',
    'Nomor bukti sudah dicantumkan sebagai Lampiran-BB di baris kasus. Di bagian lampiran, buka halaman awal yang disarankan dan tempel bukti sesuai ID. Gunakan akhiran -1, -2 dan seterusnya jika diperlukan lebih dari satu bukti.',
    'Gunakan akun, database, storage, notifikasi, dan kas khusus uji. Jangan melakukan transfer sungguhan atau menjalankan scheduler pada database yang belum terisolasi. Sensor data pribadi, kata sandi, token, tautan privat dan informasi pembayaran pada bukti.',
    'Isi rekap dan kesimpulan berdasarkan hasil nyata. Jika ada kegagalan, catat temuan, dampak, dan tindak lanjut pada bagian temuan. Jangan menghitung kasus yang belum lengkap sebagai lulus.',
]:
    para(text)
heading('4. Hasil pengujian per kelompok')
para('Status bersumber dari pernyataan penguji. Hasil aktual adalah draf yang harus dicocokkan dengan hasil sebenarnya. Lengkapi tanggal dan bukti; satu kasus dapat memerlukan beberapa bukti.')
widths = [1.5, 5.3, 6.9, 5.5, 4.5, 2.0]
for index, (first, last, name) in enumerate(groups, 1):
    heading(f'4.{index} {name}', 2)
    t = table(['ID', 'Skenario, peran dan prasyarat', 'Langkah dan data uji', 'Hasil yang diharapkan', 'Hasil aktual dan status', 'Bukti'], widths)
    for case in cases_in_group(first, last):
        cells = add_row(t, [case['id'], '', '', case['expected'], '', 'Lampiran-' + case['id'].replace('-', '')], widths)
        paragraph_breaks(cells[1], [case['title'], 'Peran dan halaman: ' + case['role'], 'Prasyarat: ' + case['prereq']])
        paragraph_breaks(cells[2], [f'{n}. {text}' for n, text in enumerate(case['steps'], 1)] + (['Perlu dicatat: ' + case['notes']] if case['notes'] else []))
        paragraph_breaks(cells[4], ['Tanggal: Belum diisi', 'Hasil aktual: ' + HASIL_AKTUAL[int(case['id'][3:])], 'Status: Lulus (pernyataan penguji)'])
    para('')
heading('5. Rekapitulasi pengujian')
para(f'Rekap awal berdasarkan pernyataan penguji bahwa seluruh kasus lulus. Periksa dan perbarui apabila bukti atau hasil aktual berbeda. Jumlah seluruh status dalam laporan ini harus sama dengan {count}.')
widths_summary = [12.7, 13]
t = table(['Keterangan', 'Jumlah'], widths_summary)
for row in [('Jumlah kasus direncanakan', str(count)), ('Lulus menurut penguji', str(count)), ('Gagal menurut penguji', '0'), ('Terhalang menurut penguji', '0'), ('Belum diuji menurut penguji', '0')]:
    add_row(t, row, widths_summary)
heading('6. Temuan, hambatan dan tindak lanjut')
para('Tambahkan baris jika ada lebih dari satu temuan. Isi hanya berdasarkan pengamatan; jangan menyimpulkan penyebab tanpa pemeriksaan.')
widths_issue = [2.5, 4.0, 8, 5.2, 6]
t = table(['No.', 'ID kasus', 'Temuan atau hambatan', 'Dampak', 'Tindak lanjut dan status'], widths_issue)
add_row(t, ['Belum diisi'] * 5, widths_issue)
heading('7. Kesimpulan')
para('Hasil pengujian dan batasan: Belum diisi')
para('Risiko atau kasus yang belum diselesaikan: Belum diisi')
para('Rekomendasi setelah pengujian: Belum diisi')
para('Nama dan tanggal penyusun: Belum diisi')
heading('8. Lampiran bukti')
para('Setiap Lampiran-BB memuat alamat awal dan bagian yang perlu didokumentasikan. Alamat berikut memakai contoh http://127.0.0.1:8000; jika aplikasi memakai alamat atau port lain, ganti bagian awalnya. Masuk dengan peran yang diminta dalam kasus. Halaman unit, tautan apresiasi dan dokumen privat dibuka dari aplikasi, bukan dengan menebak ID atau membagikan token.')
para('Gunakan bukti dari pengujian yang benar-benar dilakukan. Jika riwayat atau gambar sudah tidak tersedia setelah pembersihan, tulis bukti tidak tersedia; jangan menempelkan gambar yang dibuat ulang seolah-olah berasal dari pengujian sebelumnya. Jika diuji ulang dengan aman, catat tanggal, lingkungan dan hasil putaran baru. Jangan mengulangi tindakan destruktif, refund, penghapusan akun, atau scheduler pada data yang tidak terisolasi.')
para('Hapus informasi pribadi, email, nomor, kata sandi, token, URL privat dan bukti transfer asli. Screenshot tidak selalu cukup membuktikan seluruh langkah, timing, proses otomatis atau tidak adanya perubahan; gunakan bukti tambahan yang aman dan catat keterbatasannya.')
for index, (first, last, name) in enumerate(groups, 1):
    heading(f'Lampiran kelompok {index}. {name}', 2)
    for case in cases_in_group(first, last):
        number = int(case['id'][3:])
        paths, shot = BUKTI[number]
        p = doc.add_paragraph()
        p.add_run('Lampiran-' + case['id'].replace('-', '') + ' - ' + case['title']).bold = True
        if paths:
            p = para('Halaman awal: ')
            for i, path in enumerate(paths):
                if i:
                    p.add_run('; ')
                add_url(p, 'http://127.0.0.1:8000' + path)
        else:
            para('Halaman awal: terminal PowerShell pada folder proyek. Kasus ini bukan pemeriksaan halaman browser.')
        para('Bukti yang disarankan: ' + shot)
        para('Tanggal dan keterangan bukti: Belum diisi')
        para('Tempat menempel bukti: Belum diisi')
heading('9. Rujukan')
para('ISO/IEC/IEEE 29119-3:2021, Software and systems engineering - Software testing - Part 3: Test documentation. Informasi publik: https://www.iso.org/standard/79429.html')
para('ISTQB Certified Tester Foundation Level Syllabus versi 4.0.1, bagian pelaksanaan, pelaporan, dan ketertelusuran pengujian. https://istqb.org/wp-content/uploads/2024/11/ISTQB_CTFL_Syllabus_v4.0.1.pdf')
para('Panduan internal: docs/PANDUAN-BLACKBOX.md. Formulir ini merangkum peran, prasyarat, langkah dan hasil yang diharapkan dari panduan tersebut.')
doc.core_properties.title = 'Laporan Pengujian Black-Box Berkah Kreatif' + (' - Fungsi Inti' if args.ringkas else '')
doc.core_properties.subject = 'Formulir pengujian berdasarkan kelompok fungsi'
doc.core_properties.author = ''
doc.save(args.output)
print(f'Dibuat: {args.output} ({len(cases)} kasus, {len(groups)} tabel kelompok)')
