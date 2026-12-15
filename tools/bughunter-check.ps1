# Pemeriksaan lokal dan hanya-baca: tidak memasang alat, membaca kredensial,
# menghubungi penyedia AI, menjalankan target, atau mengubah basis data.
$ErrorActionPreference = 'Stop'

Write-Host 'Pemeriksaan alat Agentic Bug Hunter (hanya keberadaan executable)'
Write-Host 'Keberadaan executable tidak membuktikan provider, versi, atau pemindaian siap.'
Write-Host ''

$tools = @(
    @{ Name = 'bughunter'; Purpose = 'CLI utama' },
    @{ Name = 'uv'; Purpose = 'Pemasang CLI alternatif (opsional jika memakai pipx)' },
    @{ Name = 'pipx'; Purpose = 'Pemasang CLI alternatif (opsional jika memakai uv)' },
    @{ Name = 'ollama'; Purpose = 'Penyedia lokal opsional' },
    @{ Name = 'nmap'; Purpose = 'Alat recon opsional' },
    @{ Name = 'nuclei'; Purpose = 'Alat recon opsional' },
    @{ Name = 'subfinder'; Purpose = 'Alat recon opsional' },
    @{ Name = 'httpx'; Purpose = 'Alat recon opsional; periksa jenis dan versinya secara terpisah' },
    @{ Name = 'katana'; Purpose = 'Alat recon opsional' },
    @{ Name = 'ffuf'; Purpose = 'Alat recon opsional' }
)
foreach ($tool in $tools) {
    $command = Get-Command $tool.Name -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($command) {
        Write-Host ("[ADA]         {0}: {1}" -f $tool.Name, $tool.Purpose)
    } else {
        Write-Host ("[TIDAK ADA]   {0}: {1}" -f $tool.Name, $tool.Purpose)
    }
}
Write-Host ''
Write-Host 'Baca docs/PANDUAN-BUGHUNTER.md sebelum konfigurasi atau pemeriksaan aktif.'
