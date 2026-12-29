<?php
/**
 * Master Distribution & Installer Builder
 * PCB Barcode Print v2.4 (Studio Edition)
 */

$root = __DIR__;
$dist = $root . DIRECTORY_SEPARATOR . 'dist';
$scratch = $root . DIRECTORY_SEPARATOR . 'scratch';

if (!is_dir($dist)) {
    mkdir($dist, 0777, true);
}
if (!is_dir($scratch)) {
    mkdir($scratch, 0777, true);
}

$frameworkDir = 'C:\Windows\Microsoft.NET\Framework\v4.0.30319';
if (!is_dir($frameworkDir)) {
    $frameworkDir = 'C:\Windows\Microsoft.NET\Framework64\v4.0.30319';
}
$cscPath = $frameworkDir . '\csc.exe';

echo "=========================================================\n";
echo "    PCB BARCODE PRINT v2.4 - BUILDER DISTRIBUSI & SETUP   \n";
echo "=========================================================\n\n";

// 0. Kompilasi PCBBarcodePrint.exe dari Launcher.cs
echo "---------------------------------------------------------\n";
echo "0. Mengompilasi PCBBarcodePrint.exe dari Launcher.cs...\n";
echo "---------------------------------------------------------\n";

$launcherCs = $root . DIRECTORY_SEPARATOR . 'Launcher.cs';
$appExe = $root . DIRECTORY_SEPARATOR . 'PCBBarcodePrint.exe';
$appIcon = $root . DIRECTORY_SEPARATOR . 'IMG' . DIRECTORY_SEPARATOR . 'favicon.ico';
$manifest = $root . DIRECTORY_SEPARATOR . 'app.manifest';

if (file_exists($cscPath) && file_exists($launcherCs)) {
    $cscAppCmd = "\"$cscPath\" /nologo /platform:x86 /target:winexe /win32icon:\"$appIcon\" /win32manifest:\"$manifest\" " .
                 "/out:\"$appExe\" /reference:System.dll,System.Windows.Forms.dll,System.Drawing.dll /optimize+ \"$launcherCs\"";
    shell_exec($cscAppCmd);
    if (file_exists($appExe)) {
        $appSizeKb = round(filesize($appExe) / 1024, 1);
        echo "   [✓] PCBBarcodePrint.exe berhasil dikompilasi ({$appSizeKb} KB)\n";
    } else {
        echo "   [!] Kompilasi Launcher.cs gagal, memeriksa file exe yang sudah ada...\n";
    }
} else {
    echo "   [!] csc.exe atau Launcher.cs tidak ditemukan, melompati kompilasi launcher.\n";
}

$directPrintCs = $root . DIRECTORY_SEPARATOR . 'DirectPrint.cs';
$directPrintExe = $root . DIRECTORY_SEPARATOR . 'DirectPrint.exe';
if (file_exists($cscPath) && file_exists($directPrintCs)) {
    $cscDirectCmd = "\"$cscPath\" /nologo /platform:x86 /target:exe /win32manifest:\"$manifest\" /out:\"$directPrintExe\" " .
                    "/r:System.dll /r:System.Drawing.dll " .
                    "/r:\"$frameworkDir\\System.Runtime.dll\" " .
                    "/r:\"$frameworkDir\\System.Runtime.WindowsRuntime.dll\" " .
                    "/r:\"$frameworkDir\\System.Runtime.InteropServices.WindowsRuntime.dll\" " .
                    "/r:\"C:\\Windows\\System32\\WinMetadata\\Windows.Data.winmd\" " .
                    "/r:\"C:\\Windows\\System32\\WinMetadata\\Windows.Foundation.winmd\" " .
                    "/r:\"C:\\Windows\\System32\\WinMetadata\\Windows.Storage.winmd\" " .
                    "/optimize+ \"$directPrintCs\"";
    shell_exec($cscDirectCmd);
    if (file_exists($directPrintExe)) {
        $dpSizeKb = round(filesize($directPrintExe) / 1024, 1);
        echo "   [✓] DirectPrint.exe berhasil dikompilasi ({$dpSizeKb} KB)\n\n";
    }
}

// 1. Mempersiapkan dan mengompresi payload aplikasi
echo "---------------------------------------------------------\n";
echo "1. Mempersiapkan dan mengompresi payload aplikasi v2.4...\n";
echo "   (Mengabaikan cache browser, git, pdb, dan file tes)\n";
echo "---------------------------------------------------------\n";

$payloadZip = $scratch . DIRECTORY_SEPARATOR . 'payload.zip';
if (file_exists($payloadZip)) @unlink($payloadZip);

$zip = new ZipArchive();
if ($zip->open($payloadZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die("GAGAL: Tidak dapat membuat arsip payload.\n");
}

$essentialFiles = [
    'PCBBarcodePrint.exe',
    'DirectPrint.exe',
    'DirectPrint.cs',
    'app.manifest',
    'index.php',
    'mode_select.php',
    'export_record_excel.php',
    'export_record_modal.php',
    'export_ev_printed_range.php',
    'loading-swirling.css',
    'loading-swirling.php',
    'Login1.php',
    'Logout1.php',
    'Register1.php',
    'machine_id_page.php',
    'free_canvas_page.php',
    'api_print_templates.php',
    'print_template_helper.php',
    'monitoring_range_page.php',
    'api_monitoring_range.php',
    'view.php',
    'userview.php',
    'api_printers.php',
    'db_config.php',
    'db_config.json',
    'db_setup.php',
    'db_check.php',
    'print-barcode.php',
    'test.sql',
    'type_meter_options.json',
    'ev_charger_type_options.json',
    'favicon.ico',
    'PETUNJUK_PENGGUNAAN_DESKTOP.md',
    'Buat Shortcut Desktop.bat',
    'DAFTAR_PERBAIKAN.md',
    'README.md'
];

$essentialDirs = ['CSS', 'JS', 'JS2', 'IMG', 'php'];

// File/folder PHP yang tidak diaktifkan di php.ini & tools CLI yang tidak dipakai aplikasi
// Mengecualikan file mati (~37 MB, seperti icudt64.dll 26 MB) membuat installer jauh lebih kecil & cepat di-copy/load dari flashdisk
$unusedPhpNames = array_flip([
    'icudt64.dll', 'icuin64.dll', 'icuuc64.dll', 'icuio64.dll',
    'glib-2.dll', 'gmodule-2.dll', 'libenchant.dll', 'libsodium.dll', 'libsasl.dll',
    'phpdbg.exe', 'php7phpdbg.dll', 'deplister.exe', 'php7apache2_4.dll', 'php-cgi.exe', 'php-win.exe',
    'php_intl.dll', 'php_imap.dll', 'php_sqlite3.dll', 'php_tidy.dll', 'php_opcache.dll',
    'php_snmp.dll', 'php_gmp.dll', 'php_xsl.dll', 'php_soap.dll', 'php_ldap.dll',
    'php_oci8_12c.dll', 'php_dba.dll', 'php_com_dotnet.dll', 'php_xmlrpc.dll',
    'php_interbase.dll', 'php_sockets.dll', 'php_sodium.dll', 'php_odbc.dll',
    'php_pdo_oci.dll', 'php_pdo_firebird.dll', 'php_pdo_odbc.dll', 'php_enchant.dll',
    'php_phpdbg_webhelper.dll', 'php_sysvshm.dll', 'php_shmop.dll', 'php_zend_test.dll'
]);
$unusedPhpSubdirs = ['php/sasl2/', 'php/lib/'];
$canSetCompression = method_exists($zip, 'setCompressionName');

foreach ($essentialFiles as $f) {
    $full = $root . DIRECTORY_SEPARATOR . $f;
    if (file_exists($full)) {
        $entryName = str_replace('\\', '/', $f);
        $zip->addFile($full, $entryName);
        if ($canSetCompression) {
            $zip->setCompressionName($entryName, ZipArchive::CM_DEFLATE, 9);
        }
    }
}

foreach ($essentialDirs as $d) {
    $dirFull = $root . DIRECTORY_SEPARATOR . $d;
    if (!is_dir($dirFull)) continue;

    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dirFull, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );

    foreach ($files as $file) {
        $filePath = $file->getRealPath();
        $relPath = substr($filePath, strlen($root . DIRECTORY_SEPARATOR));

        // Skip unnecessary files
        if (strpos($relPath, 'tests') !== false) continue;
        if (strpos($relPath, '.bak') !== false) continue;
        if (strpos($relPath, '.phpt') !== false) continue;
        if (strpos($relPath, '.pdb') !== false) continue;

        // ZIP standard strictly requires forward slash for directories
        $zipEntryName = str_replace('\\', '/', $relPath);

        if ($d === 'php') {
            $skipPhp = false;
            foreach ($unusedPhpSubdirs as $sub) {
                if (stripos($zipEntryName, $sub) === 0) {
                    $skipPhp = true;
                    break;
                }
            }
            if ($skipPhp || isset($unusedPhpNames[basename($zipEntryName)])) {
                continue;
            }
        }

        $zip->addFile($filePath, $zipEntryName);
        if ($canSetCompression) {
            $zip->setCompressionName($zipEntryName, ZipArchive::CM_DEFLATE, 9);
        }
    }
}

$zip->close();
$zipSizeMb = round(filesize($payloadZip) / (1024 * 1024), 2);
echo "   [✓] Payload terkompresi: {$zipSizeMb} MB\n\n";

// 2. Paket Portable (v2.4 dan v2.0 untuk kompatibilitas)
echo "---------------------------------------------------------\n";
echo "2. Membuat paket Portable (dist/PCBBarcodePrint_v2.4_Portable.zip)...\n";
echo "---------------------------------------------------------\n";
$portableZip24 = $dist . DIRECTORY_SEPARATOR . 'PCBBarcodePrint_v2.4_Portable.zip';
$portableZip20 = $dist . DIRECTORY_SEPARATOR . 'PCBBarcodePrint_v2.0_Portable.zip';

copy($payloadZip, $portableZip24);
copy($payloadZip, $portableZip20); // Alias untuk link lama
echo "   [✓] Selesai: " . basename($portableZip24) . " ({$zipSizeMb} MB)\n";
echo "   [✓] Selesai (alias kompatibilitas): " . basename($portableZip20) . "\n\n";

// 3. Mengompilasi Installer Mandiri (dist/Setup_PCBBarcodePrint.exe)
echo "---------------------------------------------------------\n";
echo "3. Mengompilasi Installer Mandiri GUI (dist/Setup_PCBBarcodePrint.exe)...\n";
echo "---------------------------------------------------------\n";
$setupExe = $dist . DIRECTORY_SEPARATOR . 'Setup_PCBBarcodePrint.exe';
$installerCs = $root . DIRECTORY_SEPARATOR . 'Installer.cs';
$iconPath = $root . DIRECTORY_SEPARATOR . 'IMG' . DIRECTORY_SEPARATOR . 'favicon.ico';
$logoPng = $root . DIRECTORY_SEPARATOR . 'IMG' . DIRECTORY_SEPARATOR . 'apple-touch-icon.png';

$logoRes = file_exists($logoPng) ? "/resource:\"$logoPng\",app_logo.png " : "";

$manifestArg = file_exists($manifest) ? "/win32manifest:\"$manifest\" " : "";
$cscCmd = "\"$cscPath\" /nologo /platform:x86 /target:winexe /out:\"$setupExe\" " .
          "/win32icon:\"$iconPath\" " .
          $manifestArg .
          "/optimize+ " .
          "/r:System.dll /r:System.Windows.Forms.dll /r:System.Drawing.dll " .
          "/r:System.IO.Compression.dll /r:System.IO.Compression.FileSystem.dll /r:Microsoft.CSharp.dll " .
          "/resource:\"$payloadZip\",payload.zip " .
          "/resource:\"$iconPath\",favicon.ico " .
          $logoRes .
          "\"$installerCs\"";

shell_exec($cscCmd);

if (file_exists($setupExe)) {
    $setupSizeMb = round(filesize($setupExe) / (1024 * 1024), 2);
    echo "   [✓] Selesai: " . basename($setupExe) . " ({$setupSizeMb} MB)\n\n";
} else {
    echo "   [-] Gagal mengompilasi Installer C#.\n\n";
}

// 4. Membuat Installer Ultra-Compact 7z SFX
echo "---------------------------------------------------------\n";
echo "4. Membuat Installer Ultra-Compact 7z SFX (~17 MB)...\n";
echo "---------------------------------------------------------\n";
$sevenZip = 'C:\Program Files\7-Zip\7z.exe';
$sfxModule = 'C:\Program Files\7-Zip\7z.sfx';
if (file_exists($sevenZip) && file_exists($sfxModule)) {
    $temp7z = $scratch . DIRECTORY_SEPARATOR . 'compact_payload.7z';
    if (file_exists($temp7z)) @unlink($temp7z);

    $filesToArchive = implode(' ', array_map(function ($f) { return "\"$f\""; }, array_merge($essentialFiles, $essentialDirs)));
    $extraExcludes = '-xr!php\\sasl2 -xr!php\\lib ' . implode(' ', array_map(function ($name) { return '-xr!' . $name; }, array_keys($unusedPhpNames)));
    $cmd7z = "\"$sevenZip\" a -mx9 \"$temp7z\" $filesToArchive -xr!tests -xr!*.bak -xr!*.phpt -xr!*.pdb $extraExcludes >nul 2>&1";
    shell_exec($cmd7z);

    if (file_exists($temp7z)) {
        $sfxConfig = $scratch . DIRECTORY_SEPARATOR . 'sfx_config.txt';
        $sfxContent = ";!@Install@!UTF-8!\r\n" .
                      "Title=\"PCB Barcode Print v2.4 Setup\"\r\n" .
                      "BeginPrompt=\"Instal PCB Barcode Print v2.4 (Studio Edition) di komputer ini?\"\r\n" .
                      "ExtractTitle=\"Mengekstrak PCB Barcode Print v2.4...\"\r\n" .
                      "ExtractPathText=\"Pilih folder lokasi instalasi:\"\r\n" .
                      "ExtractPathWidth=\"280\"\r\n" .
                      "GUIFlags=\"32\"\r\n" .
                      ";!@InstallEnd@!\r\n";
        file_put_contents($sfxConfig, $sfxContent);

        $sfxExe = $dist . DIRECTORY_SEPARATOR . 'Setup_PCBBarcodePrint_UltraCompact.exe';
        copy($sfxModule, $sfxExe);
        $fp = fopen($sfxExe, 'ab');
        fwrite($fp, file_get_contents($sfxConfig));
        fwrite($fp, file_get_contents($temp7z));
        fclose($fp);

        if (file_exists($sfxExe)) {
            $sfxSizeMb = round(filesize($sfxExe) / (1024 * 1024), 2);
            echo "   [✓] Selesai: " . basename($sfxExe) . " ({$sfxSizeMb} MB)\n\n";
        }
        @unlink($temp7z);
        @unlink($sfxConfig);
    }
}

// Cleanup payload temp
@unlink($payloadZip);

echo "=========================================================\n";
echo "PAKET INSTALASI BERHASIL DIBUAT DI FOLDER 'dist/':\n";
foreach (glob($dist . '/*') as $f) {
    printf(" * %-44s : %6.2f MB\n", basename($f), filesize($f) / (1024 * 1024));
}
echo "=========================================================\n";
