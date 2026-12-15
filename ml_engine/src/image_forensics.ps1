param(
    [Parameter(Mandatory=$true)]
    [string]$ImagePath,
    [string]$ComparePath = ""
)

$ErrorActionPreference = "Stop"

Add-Type -AssemblyName System.Drawing
Add-Type -AssemblyName System.Runtime.WindowsRuntime

$csharpCode = @"
using System;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Drawing.Imaging;
using System.IO;
using System.Runtime.InteropServices;

public static class TruthLensImageForensics {
    public class ForensicsResult {
        public int width;
        public int height;
        public double std_lum;
        public double mean_lum;
        public double mean_laplacian;
        public double mean_noise_residual;
        public double mono_pct;
        public double flat_pct;
        public double sat_high_pct;
        public double solid_graphic_pct;
        public double banner_sat_pct;
        public int synth_blocks;
        public double mean_ela;
        public double median_ela;
        public double max_block_ela;
        public double ela_ratio;
        public double checker_periodicity;
        public double edge_noise_ratio;
        public string dhash;
    }

    public static ForensicsResult AnalyzeBitmap(Bitmap srcBmp) {
        // Ensure 24bpp RGB format for LockBits
        Bitmap bmp = new Bitmap(srcBmp.Width, srcBmp.Height, PixelFormat.Format24bppRgb);
        using (Graphics g = Graphics.FromImage(bmp)) {
            g.DrawImage(srcBmp, 0, 0, srcBmp.Width, srcBmp.Height);
        }

        Bitmap recomp = null;
        try {
            using (MemoryStream ms = new MemoryStream()) {
                ImageCodecInfo jpegCodec = null;
                foreach (var c in ImageCodecInfo.GetImageEncoders()) {
                    if (c.MimeType == "image/jpeg") { jpegCodec = c; break; }
                }
                using (EncoderParameters ep = new EncoderParameters(1)) {
                    ep.Param[0] = new EncoderParameter(Encoder.Quality, 90L);
                    bmp.Save(ms, jpegCodec, ep);
                }
                ms.Position = 0;
                using (Bitmap tmp = new Bitmap(ms)) {
                    recomp = new Bitmap(tmp.Width, tmp.Height, PixelFormat.Format24bppRgb);
                    using (Graphics g2 = Graphics.FromImage(recomp)) {
                        g2.DrawImage(tmp, 0, 0, tmp.Width, tmp.Height);
                    }
                }
            }

            int w = bmp.Width;
            int h = bmp.Height;

            Rectangle rect = new Rectangle(0, 0, w, h);
            BitmapData bd1 = bmp.LockBits(rect, ImageLockMode.ReadOnly, PixelFormat.Format24bppRgb);
            BitmapData bd2 = recomp.LockBits(rect, ImageLockMode.ReadOnly, PixelFormat.Format24bppRgb);

            int stride1 = bd1.Stride;
            int stride2 = bd2.Stride;
            byte[] buf1 = new byte[Math.Abs(stride1) * h];
            byte[] buf2 = new byte[Math.Abs(stride2) * h];
            Marshal.Copy(bd1.Scan0, buf1, 0, buf1.Length);
            Marshal.Copy(bd2.Scan0, buf2, 0, buf2.Length);

            bmp.UnlockBits(bd1);
            recomp.UnlockBits(bd2);

            int stepX = Math.Max(1, w / 240);
            if (stepX > 1 && (stepX % 2 == 0)) stepX++;
            int stepY = Math.Max(1, h / 240);
            if (stepY > 1 && (stepY % 2 == 0)) stepY++;

            int gridRows = 6;
            int gridCols = 6;
            double[] blockElaSums = new double[gridRows * gridCols];
            int[] blockCounts = new int[gridRows * gridCols];
            int[] blockSatCounts = new int[gridRows * gridCols];

            double sumLum = 0.0;
            double sumLumSq = 0.0;
            double totalLap = 0.0;
            double totalNoiseRes = 0.0;
            double evenGridNoise = 0.0;
            double oddGridNoise = 0.0;
            int evenCount = 0;
            int oddCount = 0;

            int lapCount = 0;
            int flatCount = 0;
            int satHigh = 0;
            int solidGraphicCount = 0;
            int monoCount = 0;
            int pixelCount = 0;
            int bannerStripTotal = 0;
            int bannerStripSatSolid = 0;

            for (int y = 1; y < h - 1; y += stepY) {
                int gy = Math.Min(gridRows - 1, (y * gridRows) / h);
                bool inBannerZone = (y < h * 0.18) || (y > h * 0.80);
                int rowOff1 = y * stride1;
                int rowOff2 = y * stride2;

                for (int x = 1; x < w - 1; x += stepX) {
                    int gx = Math.Min(gridCols - 1, (x * gridCols) / w);
                    int pOff1 = rowOff1 + x * 3;
                    int pOff2 = rowOff2 + x * 3;

                    int b = buf1[pOff1], g = buf1[pOff1 + 1], r = buf1[pOff1 + 2];
                    int br = buf2[pOff2], gr = buf2[pOff2 + 1], rr = buf2[pOff2 + 2];

                    double ela = (Math.Abs(r - rr) + Math.Abs(g - gr) + Math.Abs(b - br)) / 3.0;
                    int bIdx = gy * gridCols + gx;
                    blockElaSums[bIdx] += ela;
                    blockCounts[bIdx]++;

                    double lum = 0.299 * r + 0.587 * g + 0.114 * b;
                    sumLum += lum;
                    sumLumSq += lum * lum;

                    int maxC = Math.Max(r, Math.Max(g, b));
                    int minC = Math.Min(r, Math.Min(g, b));
                    int chroma = maxC - minC;
                    double sat = maxC > 0 ? (double)chroma / maxC : 0.0;

                    if (chroma < 12) monoCount++;
                    if (sat > 0.78 && maxC > 110) {
                        satHigh++;
                        blockSatCounts[bIdx]++;
                    }

                    int pR = rowOff1 + (x + 1) * 3;
                    int pL = rowOff1 + (x - 1) * 3;
                    int pD = (y + 1) * stride1 + x * 3;
                    int pU = (y - 1) * stride1 + x * 3;

                    double lumR = 0.299 * buf1[pR + 2] + 0.587 * buf1[pR + 1] + 0.114 * buf1[pR];
                    double lumL = 0.299 * buf1[pL + 2] + 0.587 * buf1[pL + 1] + 0.114 * buf1[pL];
                    double lumD = 0.299 * buf1[pD + 2] + 0.587 * buf1[pD + 1] + 0.114 * buf1[pD];
                    double lumU = 0.299 * buf1[pU + 2] + 0.587 * buf1[pU + 1] + 0.114 * buf1[pU];

                    double lap = Math.Abs(4.0 * lum - lumR - lumD - lumL - lumU);
                    totalLap += lap;

                    double localAvg = (lumR + lumD + lumL + lumU) * 0.25;
                    double nRes = Math.Abs(lum - localAvg);
                    totalNoiseRes += nRes;

                    if (((x + y) & 1) == 0) { evenGridNoise += nRes; evenCount++; }
                    else { oddGridNoise += nRes; oddCount++; }

                    lapCount++;

                    if (Math.Abs(lum - lumR) < 1.5 && Math.Abs(lum - lumD) < 1.5) {
                        flatCount++;
                    }
                    int rgbDiffRight = Math.Abs(r - buf1[pR + 2]) + Math.Abs(g - buf1[pR + 1]) + Math.Abs(b - buf1[pR]);
                    if (sat > 0.80 && maxC > 120 && rgbDiffRight < 12) {
                        solidGraphicCount++;
                        if (inBannerZone) bannerStripSatSolid++;
                    }
                    if (inBannerZone) bannerStripTotal++;

                    pixelCount++;
                }
            }

            // Compute 64-bit dHash
            string dhashHex = ComputeDHash(bmp);

            // Compute block ELA stats
            double[] blockMeans = new double[gridRows * gridCols];
            int validBlocks = 0;
            int synthBlocks = 0;
            double sumBlockMean = 0.0;
            for (int i = 0; i < blockMeans.Length; i++) {
                if (blockCounts[i] > 0) {
                    double m = blockElaSums[i] / blockCounts[i];
                    blockMeans[validBlocks++] = m;
                    sumBlockMean += m;
                    if ((double)blockSatCounts[i] / blockCounts[i] > 0.45) synthBlocks++;
                }
            }
            Array.Sort(blockMeans, 0, validBlocks);
            double medianEla = validBlocks > 0 ? blockMeans[validBlocks / 2] : 0.0;
            double maxEla = validBlocks > 0 ? blockMeans[validBlocks - 1] : 0.0;
            double meanEla = validBlocks > 0 ? sumBlockMean / validBlocks : 0.0;
            double elaRatio = medianEla > 0.05 ? maxEla / medianEla : maxEla * 10.0;

            double meanLum = pixelCount > 0 ? sumLum / pixelCount : 0.0;
            double varLum = pixelCount > 0 ? Math.Max(0.0, (sumLumSq / pixelCount) - (meanLum * meanLum)) : 0.0;
            double stdLum = Math.Sqrt(varLum);

            double meanLap = lapCount > 0 ? totalLap / lapCount : 0.0;
            double meanNoise = lapCount > 0 ? totalNoiseRes / lapCount : 0.0;
            double evenMean = evenCount > 0 ? evenGridNoise / evenCount : 0.0;
            double oddMean = oddCount > 0 ? oddGridNoise / oddCount : 0.0;
            double checker = Math.Abs(evenMean - oddMean) / Math.Max(0.01, meanNoise);

            return new ForensicsResult {
                width = w,
                height = h,
                std_lum = Math.Round(stdLum, 2),
                mean_lum = Math.Round(meanLum, 2),
                mean_laplacian = Math.Round(meanLap, 2),
                mean_noise_residual = Math.Round(meanNoise, 2),
                mono_pct = Math.Round(100.0 * monoCount / Math.Max(1, pixelCount), 1),
                flat_pct = Math.Round(100.0 * flatCount / Math.Max(1, pixelCount), 1),
                sat_high_pct = Math.Round(100.0 * satHigh / Math.Max(1, pixelCount), 1),
                solid_graphic_pct = Math.Round(100.0 * solidGraphicCount / Math.Max(1, pixelCount), 1),
                banner_sat_pct = Math.Round(100.0 * bannerStripSatSolid / Math.Max(1, bannerStripTotal), 1),
                synth_blocks = synthBlocks,
                mean_ela = Math.Round(meanEla, 2),
                median_ela = Math.Round(medianEla, 2),
                max_block_ela = Math.Round(maxEla, 2),
                ela_ratio = Math.Round(elaRatio, 2),
                checker_periodicity = Math.Round(checker, 4),
                edge_noise_ratio = Math.Round(meanLap / Math.Max(0.05, meanNoise), 2),
                dhash = dhashHex
            };
        } finally {
            bmp.Dispose();
            if (recomp != null) recomp.Dispose();
        }
    }

    public static string ComputeDHash(Bitmap srcBmp) {
        using (Bitmap small = new Bitmap(9, 8, PixelFormat.Format24bppRgb)) {
            using (Graphics g = Graphics.FromImage(small)) {
                g.InterpolationMode = InterpolationMode.HighQualityBilinear;
                g.DrawImage(srcBmp, 0, 0, 9, 8);
            }
            char[] hex = new char[16];
            int nibble = 0;
            int bitIdx = 0;
            int hexIdx = 0;
            for (int y = 0; y < 8; y++) {
                for (int x = 0; x < 8; x++) {
                    Color c1 = small.GetPixel(x, y);
                    Color c2 = small.GetPixel(x + 1, y);
                    double l1 = 0.299 * c1.R + 0.587 * c1.G + 0.114 * c1.B;
                    double l2 = 0.299 * c2.R + 0.587 * c2.G + 0.114 * c2.B;
                    nibble = (nibble << 1) | (l1 > l2 ? 1 : 0);
                    bitIdx++;
                    if (bitIdx == 4) {
                        hex[hexIdx++] = "0123456789abcdef"[nibble];
                        nibble = 0;
                        bitIdx = 0;
                    }
                }
            }
            return new string(hex);
        }
    }

    public static int HammingDistance(string h1, string h2) {
        if (string.IsNullOrEmpty(h1) || string.IsNullOrEmpty(h2) || h1.Length != h2.Length) return 64;
        int dist = 0;
        for (int i = 0; i < h1.Length; i++) {
            int x = Convert.ToInt32(h1[i].ToString(), 16) ^ Convert.ToInt32(h2[i].ToString(), 16);
            while (x != 0) { dist += (x & 1); x >>= 1; }
        }
        return dist;
    }
}
"@

Add-Type -TypeDefinition $csharpCode -ReferencedAssemblies System.Drawing

$asTaskGeneric = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' })[0]
function Await($WinRtTask, $ResultType) {
    $asTask = $asTaskGeneric.MakeGenericMethod($ResultType)
    $netTask = $asTask.Invoke($null, @($WinRtTask))
    $netTask.Wait(-1) | Out-Null
    $netTask.Result
}

function Invoke-WinRtOcrFromBitmap($ocrEngine, [System.Drawing.Bitmap]$bitmap) {
    if ($ocrEngine -eq $null -or $bitmap -eq $null) { return "" }
    $mem = New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
    try {
        $ms = New-Object System.IO.MemoryStream
        $bitmap.Save($ms, [System.Drawing.Imaging.ImageFormat]::Png)
        $bytes = $ms.ToArray()
        $ms.Dispose()

        $writer = New-Object Windows.Storage.Streams.DataWriter($mem)
        $writer.WriteBytes($bytes)
        $null = Await ($writer.StoreAsync()) ([UInt32])
        $null = Await ($writer.FlushAsync()) ([Boolean])
        $writer.DetachStream() | Out-Null
        $writer.Dispose()
        $mem.Seek(0)

        $dec = Await ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($mem)) ([Windows.Graphics.Imaging.BitmapDecoder])
        $upSb = Await ($dec.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
        $ocrRes2 = Await ($ocrEngine.RecognizeAsync($upSb)) ([Windows.Media.Ocr.OcrResult])
        $upSb.Dispose()
        if ($ocrRes2 -ne $null -and $ocrRes2.Text) {
            return $ocrRes2.Text.Trim()
        }
    } catch {
        return ""
    } finally {
        $mem.Dispose()
    }
    return ""
}

function Load-BitmapAndOcr([string]$path, [bool]$runOcr) {
    $full = [System.IO.Path]::GetFullPath($path)
    $bmp = $null
    $ocr = ""
    $ocrEngine = $null
    try {
        $null = [Windows.Storage.StorageFile, Windows.Storage, ContentType=WindowsRuntime]
        $null = [Windows.Graphics.Imaging.BitmapDecoder, Windows.Graphics.Imaging, ContentType=WindowsRuntime]
        $null = [Windows.Graphics.Imaging.SoftwareBitmap, Windows.Graphics.Imaging, ContentType=WindowsRuntime]
        $null = [Windows.Media.Ocr.OcrEngine, Windows.Media.Ocr, ContentType=WindowsRuntime]
        $null = [Windows.Media.Ocr.OcrResult, Windows.Media.Ocr, ContentType=WindowsRuntime]
        $null = [Windows.Storage.Streams.DataWriter, Windows.Storage.Streams, ContentType=WindowsRuntime]
        $null = [Windows.Globalization.Language, Windows.Globalization, ContentType=WindowsRuntime]

        $sf = Await ([Windows.Storage.StorageFile]::GetFileFromPathAsync($full)) ([Windows.Storage.StorageFile])
        $stream = Await ($sf.OpenAsync([Windows.Storage.FileAccessMode]::Read)) ([Windows.Storage.Streams.IRandomAccessStream])
        $decoder = Await ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($stream)) ([Windows.Graphics.Imaging.BitmapDecoder])
        $sb = Await ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])

        if ($runOcr) {
            $ocrEngine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromUserProfileLanguages()
            if ($ocrEngine -eq $null) {
                $ocrEngine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromLanguage((New-Object Windows.Globalization.Language("en-US")))
            }
            if ($ocrEngine -ne $null) {
                $ocrRes = Await ($ocrEngine.RecognizeAsync($sb)) ([Windows.Media.Ocr.OcrResult])
                if ($ocrRes -ne $null -and $ocrRes.Text) {
                    $ocr = $ocrRes.Text.Trim()
                }
            }
        }

        try {
            $bmp = New-Object System.Drawing.Bitmap($full)
        } catch {
            $memPng = New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
            $enc = Await ([Windows.Graphics.Imaging.BitmapEncoder]::CreateAsync([Windows.Graphics.Imaging.BitmapEncoder]::PngEncoderId, $memPng)) ([Windows.Graphics.Imaging.BitmapEncoder])
            $enc.SetSoftwareBitmap($sb)
            $null = Await ($enc.FlushAsync()) ([Windows.Foundation.IAsyncAction])
            $netStream = [System.IO.WindowsRuntimeStreamExtensions]::AsStream($memPng.GetInputStreamAt(0))
            $bmp = New-Object System.Drawing.Bitmap($netStream)
        }
        $sb.Dispose()
        $stream.Dispose()
    } catch {
        $bmp = New-Object System.Drawing.Bitmap($full)
    }

    if ($runOcr -and $bmp -ne $null -and $ocrEngine -ne $null) {
        $wordCount = ($ocr -split '\s+' | Where-Object { $_ -match '[A-Za-z0-9]' }).Count
        if ($wordCount -lt 4 -and $bmp.Width -lt 1400) {
            $scale = if ($bmp.Width -lt 600) { 3 } else { 2 }
            $upW = [Math]::Min(2400, $bmp.Width * $scale)
            $upH = [Math]::Min(2400, $bmp.Height * $scale)
            $upBmp = New-Object System.Drawing.Bitmap($upW, $upH, [System.Drawing.Imaging.PixelFormat]::Format24bppRgb)
            $g = [System.Drawing.Graphics]::FromImage($upBmp)
            $g.Clear([System.Drawing.Color]::White)
            $g.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
            $g.DrawImage($bmp, 0, 0, $upW, $upH)
            $g.Dispose()
            $upOcr = Invoke-WinRtOcrFromBitmap $ocrEngine $upBmp
            $upBmp.Dispose()
            $upWords = ($upOcr -split '\s+' | Where-Object { $_ -match '[A-Za-z0-9]' }).Count
            if ($upWords -gt $wordCount -or ($upWords -eq $wordCount -and $upOcr.Length -gt $ocr.Length)) {
                $ocr = $upOcr
            }
        }
    }

    return @{ bmp = $bmp; ocr = $ocr }
}

$mainData = Load-BitmapAndOcr $ImagePath $true
$res = [TruthLensImageForensics]::AnalyzeBitmap($mainData.bmp)
$mainData.bmp.Dispose()

$compareDist = $null
if (-not [string]::IsNullOrWhiteSpace($ComparePath) -and (Test-Path $ComparePath)) {
    $cmpData = Load-BitmapAndOcr $ComparePath $false
    $cmpHash = [TruthLensImageForensics]::ComputeDHash($cmpData.bmp)
    $cmpData.bmp.Dispose()
    $compareDist = [TruthLensImageForensics]::HammingDistance($res.dhash, $cmpHash)
}

$output = [ordered]@{
    success = $true
    width = $res.width
    height = $res.height
    std_lum = $res.std_lum
    mean_lum = $res.mean_lum
    mean_laplacian = $res.mean_laplacian
    mean_noise_residual = $res.mean_noise_residual
    mono_pct = $res.mono_pct
    flat_pct = $res.flat_pct
    sat_high_pct = $res.sat_high_pct
    solid_graphic_pct = $res.solid_graphic_pct
    banner_sat_pct = $res.banner_sat_pct
    synth_blocks = $res.synth_blocks
    mean_ela = $res.mean_ela
    median_ela = $res.median_ela
    max_block_ela = $res.max_block_ela
    ela_ratio = $res.ela_ratio
    checker_periodicity = $res.checker_periodicity
    edge_noise_ratio = $res.edge_noise_ratio
    dhash = $res.dhash
    ocr_text = $mainData.ocr
    compare_hamming = $compareDist
}

$output | ConvertTo-Json -Compress
