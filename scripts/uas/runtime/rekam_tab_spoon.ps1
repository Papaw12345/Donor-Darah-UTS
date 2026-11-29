# Menangkap otomatis setiap tab transformasi Spoon yang menjadi aktif (judul jendela "Spoon - tr_*"), satu gambar per nama.
# Tidak mengklik apa pun; hanya membaca judul jendela dan memanggil ambil_bukti_gui.ps1. Berhenti sesudah $Maks nama atau $Menit habis.
param([int]$Maks = 11, [int]$Menit = 12)
$helper = Join-Path $PSScriptRoot 'ambil_bukti_gui.ps1'
$sudah = @{}
$batas = (Get-Date).AddMinutes($Menit)
while ((Get-Date) -lt $batas -and $sudah.Count -lt $Maks) {
  $w = Get-Process -ErrorAction SilentlyContinue | Where-Object { $_.MainWindowTitle -like 'Spoon - tr_*' } | Select-Object -First 1
  if ($w) {
    $nama = $w.MainWindowTitle.Substring(8).Trim()
    if (-not $sudah.ContainsKey($nama)) {
      Start-Sleep -Milliseconds 1800   # beri waktu kanvas digambar
      $w2 = Get-Process -Id $w.Id -ErrorAction SilentlyContinue
      if ($w2 -and $w2.MainWindowTitle.Substring(8).Trim() -eq $nama) {
        & $helper -Kode ("SFT_" + ($nama -replace '[^A-Za-z0-9_]', '_')) -Folder shots_final -Judul ("Spoon - " + $nama)
        $sudah[$nama] = $true
        Write-Output "TERTANGKAP $($sudah.Count)/$Maks : $nama"
      }
    }
  }
  Start-Sleep -Milliseconds 500
}
Write-Output "SELESAI: $($sudah.Count) tab tertangkap: $(($sudah.Keys | Sort-Object) -join ', ')"
