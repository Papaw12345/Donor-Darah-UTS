# Menangkap otomatis setiap dialog Java baru (judul selain jendela utama "Spoon - ...") sekali per judul.
# Tidak mengklik apa pun. Berhenti sesudah $Maks dialog atau $Menit habis.
param([int]$Maks = 4, [int]$Menit = 10, [string]$Awalan = 'SFD')
$helper = Join-Path $PSScriptRoot 'ambil_bukti_gui.ps1'
$sudah = @{}
$batas = (Get-Date).AddMinutes($Menit)
while ((Get-Date) -lt $batas -and $sudah.Count -lt $Maks) {
  $judul = @(& $helper -Daftar | ForEach-Object { ($_ -replace '\s+\(\d+x\d+\)\s*$', '').Trim() } |
             Where-Object { $_ -and $_ -notlike 'Spoon - *' -and $_ -ne 'Spoon' -and -not $sudah.ContainsKey($_) })
  foreach ($j in $judul) {
    Start-Sleep -Milliseconds 1500
    $masih = @(& $helper -Daftar | ForEach-Object { ($_ -replace '\s+\(\d+x\d+\)\s*$', '').Trim() }) -contains $j
    if ($masih) {
      & $helper -Kode ("{0}_{1}" -f $Awalan, ($j -replace '[^A-Za-z0-9]+', '_').Trim('_')) -Folder shots_final -Judul $j
      $sudah[$j] = $true
      Write-Output "TERTANGKAP $($sudah.Count)/$Maks : $j"
    }
  }
  Start-Sleep -Milliseconds 700
}
Write-Output "SELESAI: $($sudah.Count) dialog: $(($sudah.Keys | Sort-Object) -join ' | ')"
