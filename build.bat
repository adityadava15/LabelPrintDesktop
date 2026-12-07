@echo off
echo ==============================================
echo Compiling PCBBarcodePrint.exe ^& DirectPrint.exe (32/64-bit x86) ...
echo ==============================================
set "FW32=C:\Windows\Microsoft.NET\Framework\v4.0.30319"
"%FW32%\csc.exe" /nologo /platform:x86 /target:winexe /win32icon:"IMG\favicon.ico" /win32manifest:"app.manifest" /out:"PCBBarcodePrint.exe" /reference:System.dll,System.Windows.Forms.dll,System.Drawing.dll /optimize+ "Launcher.cs"
"%FW32%\csc.exe" /nologo /platform:x86 /target:exe /win32manifest:"app.manifest" /out:"DirectPrint.exe" /r:System.dll /r:System.Drawing.dll /r:"%FW32%\System.Runtime.dll" /r:"%FW32%\System.Runtime.WindowsRuntime.dll" /r:"%FW32%\System.Runtime.InteropServices.WindowsRuntime.dll" /r:"C:\Windows\System32\WinMetadata\Windows.Data.winmd" /r:"C:\Windows\System32\WinMetadata\Windows.Foundation.winmd" /r:"C:\Windows\System32\WinMetadata\Windows.Storage.winmd" /optimize+ "DirectPrint.cs"
if %ERRORLEVEL% EQU 0 (
    echo.
    echo [SUKSES] PCBBarcodePrint.exe ^& DirectPrint.exe berhasil dikompilasi!
) else (
    echo.
    echo [GAGAL] Kompilasi gagal. Periksa pesan error di atas.
)
echo.
