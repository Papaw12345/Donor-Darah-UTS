# Mengambil screenshot NYATA satu jendela/dialog Spoon atau Schema Workbench (proses Java) berdasarkan judul, lalu menyimpannya
# sebagai bukti S20..S32 / W01..W06. Tidak mengklik apa pun. Jendela dipilih dengan judul (bukan fokus), jadi boleh dijalankan
# dari terminal saat dialog sedang terbuka.
#   Contoh: & .\ambil_bukti_gui.ps1 -Kode S20                       (otomatis: dialog Java terbaru selain jendela utama)
#           & .\ambil_bukti_gui.ps1 -Kode S30 -Judul 'Spoon -'       (jendela utama Spoon)
#           & .\ambil_bukti_gui.ps1 -Daftar                         (hanya menampilkan judul jendela Java yang terlihat)
param([string]$Kode, [string]$Judul, [switch]$Daftar, [string]$Folder = 'shots_owner')
$Out = Join-Path $PSScriptRoot $Folder
New-Item -ItemType Directory -Force $Out | Out-Null
Add-Type -AssemblyName System.Drawing
if (-not ('BuktiWin' -as [type])) {
Add-Type @"
using System; using System.Text; using System.Collections.Generic; using System.Runtime.InteropServices;
public class BuktiWin {
  public delegate bool EnumProc(IntPtr h, IntPtr p);
  [DllImport("user32.dll")] public static extern bool EnumWindows(EnumProc cb, IntPtr p);
  [DllImport("user32.dll")] public static extern bool IsWindowVisible(IntPtr h);
  [DllImport("user32.dll")] public static extern int GetWindowText(IntPtr h, StringBuilder s, int n);
  [DllImport("user32.dll")] public static extern uint GetWindowThreadProcessId(IntPtr h, out uint pid);
  [DllImport("user32.dll")] public static extern bool GetWindowRect(IntPtr h, out RECT r);
  [DllImport("user32.dll")] public static extern bool PrintWindow(IntPtr h, IntPtr hdc, uint f);
  public struct RECT { public int L,T,R,B; }
  public static List<object[]> Daftar(HashSet<uint> pids) {
    var hasil = new List<object[]>();
    EnumWindows((h, p) => { uint pid; GetWindowThreadProcessId(h, out pid);
      if (pids.Contains(pid) && IsWindowVisible(h)) { var sb = new StringBuilder(256); GetWindowText(h, sb, 256);
        RECT r; GetWindowRect(h, out r); if (sb.Length > 0 && r.R - r.L > 50) hasil.Add(new object[]{h, sb.ToString(), r.R - r.L, r.B - r.T}); }
      return true; }, IntPtr.Zero);
    return hasil; } }
"@ }
$pids = New-Object 'System.Collections.Generic.HashSet[uint32]'
Get-Process java, javaw -ErrorAction SilentlyContinue | ForEach-Object { [void]$pids.Add([uint32]$_.Id) }
$jendela = [BuktiWin]::Daftar($pids)   # urutan Z: paling atas lebih dulu
if ($Daftar -or -not $Kode) { $jendela | ForEach-Object { "{0}  ({1}x{2})" -f $_[1], $_[2], $_[3] }; return }
$pilih = if ($Judul) { $jendela | Where-Object { $_[1] -like "*$Judul*" } | Select-Object -First 1 }
         else { $jendela | Where-Object { $_[1] -notlike 'Spoon -*' -and $_[1] -notlike '*Schema Workbench*' } | Select-Object -First 1 }
if (-not $pilih) { "TIDAK DITEMUKAN. Jendela Java yang terlihat:"; $jendela | ForEach-Object { "  " + $_[1] }; exit 1 }
$h = $pilih[0]; $r = New-Object BuktiWin+RECT; [void][BuktiWin]::GetWindowRect($h, [ref]$r)
$bmp = New-Object Drawing.Bitmap ($r.R - $r.L), ($r.B - $r.T); $g = [Drawing.Graphics]::FromImage($bmp); $hdc = $g.GetHdc()
$ok = [BuktiWin]::PrintWindow($h, $hdc, 2); $g.ReleaseHdc($hdc); $g.Dispose()
$file = Join-Path $Out ("{0}_{1:yyyyMMdd_HHmmss}.png" -f $Kode, (Get-Date))
$bmp.Save($file, [Drawing.Imaging.ImageFormat]::Png); $bmp.Dispose()
"OK $Kode <- jendela '$($pilih[1])' ($($r.R - $r.L)x$($r.B - $r.T)), PrintWindow=$ok -> $file"
