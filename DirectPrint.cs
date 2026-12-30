using System;
using System.IO;
using System.Text;
using System.Net.Sockets;
using System.Diagnostics;
using System.Threading;
using System.Threading.Tasks;
using System.Collections.Generic;
using System.Runtime.InteropServices;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Drawing.Imaging;
using Microsoft.Win32;
using Windows.Data.Pdf;
using Windows.Foundation;
using Windows.Storage;
using Windows.Storage.Streams;

namespace PCBBarcodePrint
{
    class DirectPrint
    {
        #region Win32 Spooler, GDI, Kernel32 Overlapped USB & PnP Configuration Manager Interop
        [DllImport("winspool.drv", CharSet = CharSet.Auto, SetLastError = true)]
        static extern bool OpenPrinter(string pPrinterName, out IntPtr phPrinter, ref PRINTER_DEFAULTS pDefault);

        [DllImport("winspool.drv", CharSet = CharSet.Auto, SetLastError = true)]
        static extern bool OpenPrinter(string pPrinterName, out IntPtr phPrinter, IntPtr pDefault);

        [DllImport("winspool.drv", SetLastError = true)]
        static extern bool ClosePrinter(IntPtr hPrinter);

        [DllImport("winspool.drv", CharSet = CharSet.Auto, SetLastError = true)]
        static extern bool GetPrinter(IntPtr hPrinter, uint Level, IntPtr pPrinter, uint cbBuf, out uint pcbNeeded);

        [DllImport("winspool.drv", CharSet = CharSet.Auto, SetLastError = true)]
        static extern bool SetPrinter(IntPtr hPrinter, uint Level, IntPtr pPrinter, uint Command);

        [DllImport("winspool.drv", CharSet = CharSet.Auto, SetLastError = true)]
        static extern bool EnumPrinters(uint Flags, string Name, uint Level, IntPtr pPrinterEnum, uint cbBuf, out uint pcbNeeded, out uint pcReturned);

        [DllImport("winspool.drv", CharSet = CharSet.Auto, SetLastError = true)]
        static extern bool EnumJobs(IntPtr hPrinter, uint FirstJob, uint NoJobs, uint Level, IntPtr pJob, uint cbBuf, out uint pcbNeeded, out uint pcReturned);

        [DllImport("winspool.drv", SetLastError = true)]
        static extern bool SetJob(IntPtr hPrinter, uint JobId, uint Level, IntPtr pJob, uint Command);

        [DllImport("winspool.drv", EntryPoint = "StartDocPrinterW", CharSet = CharSet.Unicode, ExactSpelling = true, SetLastError = true)]
        static extern uint StartDocPrinterW(IntPtr hPrinter, uint Level, ref DOC_INFO_1W pDocInfo);

        [DllImport("winspool.drv", SetLastError = true)]
        static extern bool EndDocPrinter(IntPtr hPrinter);

        [DllImport("winspool.drv", SetLastError = true)]
        static extern bool StartPagePrinter(IntPtr hPrinter);

        [DllImport("winspool.drv", SetLastError = true)]
        static extern bool EndPagePrinter(IntPtr hPrinter);

        [DllImport("winspool.drv", SetLastError = true)]
        static extern bool WritePrinter(IntPtr hPrinter, byte[] pBytes, uint dwCount, out uint dwWritten);

        [DllImport("winspool.drv", CharSet = CharSet.Unicode, ExactSpelling = true, SetLastError = true)]
        static extern int DocumentPropertiesW(
            IntPtr hwnd,
            IntPtr hPrinter,
            string pDeviceName,
            IntPtr pDevModeOutput,
            IntPtr pDevModeInput,
            int fMode);

        [DllImport("winspool.drv", CharSet = CharSet.Unicode, ExactSpelling = true, SetLastError = true)]
        static extern int DeviceCapabilitiesW(
            string pDevice,
            string pPort,
            ushort fwCapability,
            IntPtr pOutput,
            IntPtr pDevMode);

        [DllImport("cfgmgr32.dll", CharSet = CharSet.Unicode)]
        static extern int CM_Locate_DevNode(out uint pdnDevInst, string pDeviceID, uint ulFlags);

        [DllImport("cfgmgr32.dll")]
        static extern int CM_Get_DevNode_Status(out uint pulStatus, out uint pulProblemNumber, uint dnDevInst, uint ulFlags);

        [DllImport("kernel32.dll", CharSet = CharSet.Unicode, ExactSpelling = true, SetLastError = true)]
        static extern IntPtr CreateFileW(
            string lpFileName,
            uint dwDesiredAccess,
            uint dwShareMode,
            IntPtr lpSecurityAttributes,
            uint dwCreationDisposition,
            uint dwFlagsAndAttributes,
            IntPtr hTemplateFile);

        [DllImport("kernel32.dll", SetLastError = true)]
        static extern bool ReadFile(
            IntPtr hFile,
            IntPtr lpBuffer,
            uint nNumberOfBytesToRead,
            out uint lpNumberOfBytesRead,
            IntPtr lpOverlapped);

        [DllImport("kernel32.dll", SetLastError = true)]
        static extern bool WriteFile(
            IntPtr hFile,
            IntPtr lpBuffer,
            uint nNumberOfBytesToWrite,
            out uint lpNumberOfBytesWritten,
            IntPtr lpOverlapped);

        [DllImport("kernel32.dll", CharSet = CharSet.Unicode, ExactSpelling = true, SetLastError = true)]
        static extern IntPtr CreateEventW(
            IntPtr lpEventAttributes,
            bool bManualReset,
            bool bInitialState,
            string lpName);

        [DllImport("kernel32.dll", SetLastError = true)]
        static extern uint WaitForSingleObject(IntPtr hHandle, uint dwMilliseconds);

        [DllImport("kernel32.dll", SetLastError = true)]
        static extern bool GetOverlappedResult(
            IntPtr hFile,
            IntPtr lpOverlapped,
            out uint lpNumberOfBytesTransferred,
            bool bWait);

        [DllImport("kernel32.dll", SetLastError = true)]
        static extern bool CancelIo(IntPtr hFile);

        [DllImport("kernel32.dll", SetLastError = true)]
        static extern bool CloseHandle(IntPtr hObject);

        [DllImport("gdi32.dll", CharSet = CharSet.Unicode, ExactSpelling = true, SetLastError = true)]
        static extern IntPtr CreateDCW(
            string lpszDriver,
            string lpszDevice,
            string lpszOutput,
            IntPtr lpInitData);

        [DllImport("gdi32.dll", SetLastError = true)]
        static extern bool DeleteDC(IntPtr hdc);

        [DllImport("gdi32.dll", CharSet = CharSet.Unicode, ExactSpelling = true, SetLastError = true)]
        static extern int StartDocW(IntPtr hdc, ref DOCINFOW lpdi);

        [DllImport("gdi32.dll", SetLastError = true)]
        static extern int EndDoc(IntPtr hdc);

        [DllImport("gdi32.dll", SetLastError = true)]
        static extern int AbortDoc(IntPtr hdc);

        [DllImport("gdi32.dll", SetLastError = true)]
        static extern int StartPage(IntPtr hdc);

        [DllImport("gdi32.dll", SetLastError = true)]
        static extern int EndPage(IntPtr hdc);

        [DllImport("gdi32.dll")]
        static extern int GetDeviceCaps(IntPtr hdc, int nIndex);

        [DllImport("gdi32.dll")]
        static extern int SetStretchBltMode(IntPtr hdc, int mode);

        [DllImport("gdi32.dll")]
        static extern int StretchDIBits(
            IntPtr hdc,
            int xDest,
            int yDest,
            int DestWidth,
            int DestHeight,
            int xSrc,
            int ySrc,
            int SrcWidth,
            int SrcHeight,
            byte[] lpBits,
            byte[] lpbmi,
            uint iUsage,
            uint rop);

        const int LOGPIXELSX = 88;
        const int LOGPIXELSY = 90;
        const int PHYSICALWIDTH = 110;
        const int PHYSICALHEIGHT = 111;
        const int PHYSICALOFFSETX = 112;
        const int PHYSICALOFFSETY = 113;

        const int COLORONCOLOR = 3;
        const uint DIB_RGB_COLORS = 0;
        const uint SRCCOPY = 0x00CC0020;

        const int DM_OUT_BUFFER = 2;
        const int DM_IN_BUFFER = 8;
        const int DM_ORIENTATION = 0x00000001;
        const int DM_PAPERSIZE = 0x00000002;
        const int DM_PAPERLENGTH = 0x00000004;
        const int DM_PAPERWIDTH = 0x00000008;
        const int DM_COPIES = 0x00000100;

        const short DMORIENT_PORTRAIT = 1;
        const short DMORIENT_LANDSCAPE = 2;
        const short DMPAPER_USER = 256;

        const ushort DC_PAPERS = 2;
        const ushort DC_PAPERSIZE = 3;

        const uint CM_LOCATE_DEVNODE_NORMAL = 0x00000000;
        const int CR_SUCCESS = 0;
        const uint DN_STARTED = 0x00000008;

        const uint PRINTER_ENUM_LOCAL = 0x00000002;
        const uint PRINTER_ENUM_CONNECTIONS = 0x00000004;

        const uint PRINTER_ACCESS_ADMINISTER = 0x00000004;
        const uint PRINTER_ACCESS_USE = 0x00000008;
        const uint PRINTER_ALL_ACCESS = 0x000F000C;

        const uint PRINTER_CONTROL_PURGE = 3;

        const uint JOB_CONTROL_CANCEL = 3;
        const uint JOB_CONTROL_DELETE = 5;

        const uint PRINTER_ATTRIBUTE_WORK_OFFLINE = 0x00000400;

        const uint PRINTER_STATUS_PAUSED = 0x00000001;
        const uint PRINTER_STATUS_ERROR = 0x00000002;
        const uint PRINTER_STATUS_PAPER_JAM = 0x00000008;
        const uint PRINTER_STATUS_PAPER_OUT = 0x00000010;
        const uint PRINTER_STATUS_PAPER_PROBLEM = 0x00000040;
        const uint PRINTER_STATUS_OFFLINE = 0x00000080;
        const uint PRINTER_STATUS_NOT_AVAILABLE = 0x00001000;
        const uint PRINTER_STATUS_TONER_LOW = 0x00020000;
        const uint PRINTER_STATUS_NO_TONER = 0x00040000;
        const uint PRINTER_STATUS_USER_INTERVENTION = 0x00100000;
        const uint PRINTER_STATUS_DOOR_OPEN = 0x00400000;
        const uint PRINTER_STATUS_SERVER_UNKNOWN = 0x00800000;

        const uint JOB_STATUS_PAUSED = 0x00000001;
        const uint JOB_STATUS_ERROR = 0x00000002;
        const uint JOB_STATUS_DELETING = 0x00000004;
        const uint JOB_STATUS_SPOOLING = 0x00000008;
        const uint JOB_STATUS_OFFLINE = 0x00000020;
        const uint JOB_STATUS_PAPEROUT = 0x00000040;
        const uint JOB_STATUS_DELETED = 0x00000100;
        const uint JOB_STATUS_BLOCKED_DEVQ = 0x00000200;
        const uint JOB_STATUS_USER_INTERVENTION = 0x00000400;
        const uint JOB_STATUS_RESTART = 0x00000800;

        const uint GENERIC_READ = 0x80000000;
        const uint GENERIC_WRITE = 0x40000000;
        const uint FILE_SHARE_READ = 0x00000001;
        const uint FILE_SHARE_WRITE = 0x00000002;
        const uint OPEN_EXISTING = 3;
        const uint FILE_FLAG_OVERLAPPED = 0x40000000;
        const uint WAIT_OBJECT_0 = 0x00000000;

        const int ERROR_FILE_NOT_FOUND = 2;
        const int ERROR_PATH_NOT_FOUND = 3;
        const int ERROR_ACCESS_DENIED = 5;
        const int ERROR_BAD_COMMAND = 22;
        const int ERROR_GEN_FAILURE = 31;
        const int ERROR_SHARING_VIOLATION = 32;
        const int ERROR_DEV_NOT_EXIST = 55;
        const int ERROR_IO_PENDING = 997;
        const int ERROR_DEVICE_NOT_CONNECTED = 1167;

        static readonly IntPtr INVALID_HANDLE_VALUE = new IntPtr(-1);

        // Windows.Graphics.Imaging.BitmapEncoder.BmpEncoderId (uncompressed BMP, zero PNG deflate overhead)
        static readonly Guid BmpEncoderGuid = new Guid("69be8bb4-d66d-47c8-865a-ed1589433782");

        [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
        struct DOCINFOW
        {
            public int cbSize;
            [MarshalAs(UnmanagedType.LPWStr)] public string lpszDocName;
            [MarshalAs(UnmanagedType.LPWStr)] public string lpszOutput;
            [MarshalAs(UnmanagedType.LPWStr)] public string lpszDatatype;
            public uint fwType;
        }

        [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
        struct DOC_INFO_1W
        {
            [MarshalAs(UnmanagedType.LPWStr)] public string pDocName;
            [MarshalAs(UnmanagedType.LPWStr)] public string pOutputFile;
            [MarshalAs(UnmanagedType.LPWStr)] public string pDatatype;
        }

        [StructLayout(LayoutKind.Sequential)]
        struct OVERLAPPED
        {
            public IntPtr Internal;
            public IntPtr InternalHigh;
            public uint Offset;
            public uint OffsetHigh;
            public IntPtr hEvent;
        }

        [StructLayout(LayoutKind.Sequential)]
        struct PRINTER_DEFAULTS
        {
            public IntPtr pDatatype;
            public IntPtr pDevMode;
            public uint DesiredAccess;
        }

        [StructLayout(LayoutKind.Sequential)]
        struct SYSTEMTIME
        {
            public ushort wYear;
            public ushort wMonth;
            public ushort wDayOfWeek;
            public ushort wDay;
            public ushort wHour;
            public ushort wMinute;
            public ushort wSecond;
            public ushort wMilliseconds;
        }

        [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Auto)]
        struct PRINTER_INFO_2
        {
            [MarshalAs(UnmanagedType.LPTStr)] public string pServerName;
            [MarshalAs(UnmanagedType.LPTStr)] public string pPrinterName;
            [MarshalAs(UnmanagedType.LPTStr)] public string pShareName;
            [MarshalAs(UnmanagedType.LPTStr)] public string pPortName;
            [MarshalAs(UnmanagedType.LPTStr)] public string pDriverName;
            [MarshalAs(UnmanagedType.LPTStr)] public string pComment;
            [MarshalAs(UnmanagedType.LPTStr)] public string pLocation;
            public IntPtr pDevMode;
            [MarshalAs(UnmanagedType.LPTStr)] public string pSepFile;
            [MarshalAs(UnmanagedType.LPTStr)] public string pPrintProcessor;
            [MarshalAs(UnmanagedType.LPTStr)] public string pDatatype;
            [MarshalAs(UnmanagedType.LPTStr)] public string pParameters;
            public IntPtr pSecurityDescriptor;
            public uint Attributes;
            public uint Priority;
            public uint DefaultPriority;
            public uint StartTime;
            public uint UntilTime;
            public uint Status;
            public uint cJobs;
            public uint AveragePPM;
        }

        [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Auto)]
        struct JOB_INFO_1
        {
            public uint JobId;
            [MarshalAs(UnmanagedType.LPTStr)] public string pPrinterName;
            [MarshalAs(UnmanagedType.LPTStr)] public string pMachineName;
            [MarshalAs(UnmanagedType.LPTStr)] public string pUserName;
            [MarshalAs(UnmanagedType.LPTStr)] public string pDocument;
            [MarshalAs(UnmanagedType.LPTStr)] public string pDatatype;
            [MarshalAs(UnmanagedType.LPTStr)] public string pStatus;
            public uint Status;
            public uint Priority;
            public uint Position;
            public uint TotalPages;
            public uint PagesPrinted;
            public SYSTEMTIME Submitted;
        }
        #endregion

        private class PageMeta
        {
            public double WidthDip;
            public double HeightDip;
            public int Width100;
            public int Height100;
        }

        private class PreRendered1bppPage
        {
            public byte[] DibBits;
            public byte[] Bmi;
            public int DibStride;
            public int SrcW;
            public int SrcH;
            public int DevW;
            public int DevH;
            public double WidthDip;
            public double HeightDip;
        }

        private class UsbInterfaceCandidate
        {
            public string SymbolicPath;
            public string DeviceInstance;
            public int PortNumber;
            public string PortDescription;
            public string SerialNumber;
            public bool IsZebraVid;
            public bool IsOnline;
        }

        private class PrinterHardwareInfo
        {
            public bool IsOnline;
            public bool IsZebra;
            public string UsbDevicePath;
            public string DeviceInstance;
            public string TcpHost;
            public int TcpPort;
        }

        private class ZebraHsStatus
        {
            public bool Valid;
            public bool Paused;
            public bool PaperOut;
            public bool HeadUp;
            public bool RibbonOut;
            public bool OverTemp;
            public bool BufferFull;
            public bool PartialFormat;
            public int FormatsInBuffer;
        }

        private class SafetyEvaluation
        {
            public bool Triggered;
            public string SafetyCode; // "PRINTER_PAUSED_OR_STOPPED" or "PRINTER_OFFLINE"
            public string SafetyTitle;
            public string Reason;
            public string PortName;
            public bool IsOnline;
            public bool IsPaused;
            public int ActiveJobs;
            public bool ZebraHsOk;
            public int BufferFormats;
            public int CancelledJobs;
            public string CancelledJobNames;
        }

        /**
         * Membuka handle printer dalam mode ringan (Read/Use) tanpa mengunci port monitor USB saat streaming cetak.
         */
        private static bool OpenPrinterReadOnly(string printerName, out IntPtr hPrinter)
        {
            hPrinter = IntPtr.Zero;
            if (OpenPrinter(printerName, out hPrinter, IntPtr.Zero))
            {
                return true;
            }
            PRINTER_DEFAULTS defs = new PRINTER_DEFAULTS
            {
                pDatatype = IntPtr.Zero,
                pDevMode = IntPtr.Zero,
                DesiredAccess = PRINTER_ACCESS_USE
            };
            return OpenPrinter(printerName, out hPrinter, ref defs);
        }

        /**
         * Membuka handle printer dengan akses Admin hanya saat benar-benar perlu membatalkan/purge job.
         */
        private static bool OpenPrinterAdmin(string printerName, out IntPtr hPrinter, out bool hasAdminAccess)
        {
            hPrinter = IntPtr.Zero;
            hasAdminAccess = false;
            PRINTER_DEFAULTS defs = new PRINTER_DEFAULTS
            {
                pDatatype = IntPtr.Zero,
                pDevMode = IntPtr.Zero,
                DesiredAccess = PRINTER_ALL_ACCESS
            };

            if (OpenPrinter(printerName, out hPrinter, ref defs))
            {
                hasAdminAccess = true;
                return true;
            }

            defs.DesiredAccess = PRINTER_ACCESS_USE | PRINTER_ACCESS_ADMINISTER;
            if (OpenPrinter(printerName, out hPrinter, ref defs))
            {
                hasAdminAccess = true;
                return true;
            }

            if (OpenPrinter(printerName, out hPrinter, IntPtr.Zero))
            {
                hasAdminAccess = false;
                return true;
            }

            return false;
        }

        private static bool ContainsAnyIgnoreCase(string haystack, string[] needles)
        {
            if (string.IsNullOrEmpty(haystack)) return false;
            for (int i = 0; i < needles.Length; i++)
            {
                if (haystack.IndexOf(needles[i], StringComparison.OrdinalIgnoreCase) >= 0)
                {
                    return true;
                }
            }
            return false;
        }

        private static bool IsZebraIdentifier(string printerName, string driverName, string extraDesc)
        {
            string[] zebraTokens = new string[]
            {
                "ZDesigner", "Zebra", "ZTC", "GK420", "GX420", "GX430",
                "GT800", "GC420", "ZD2", "ZD4", "ZD6", "ZT2", "ZT4", "ZT6",
                "LP 28", "TLP 28", "VID_0A5F"
            };
            return ContainsAnyIgnoreCase(printerName, zebraTokens) ||
                   ContainsAnyIgnoreCase(driverName, zebraTokens) ||
                   ContainsAnyIgnoreCase(extraDesc, zebraTokens);
        }

        private static bool IsDevNodeStarted(string deviceInstanceId)
        {
            if (string.IsNullOrWhiteSpace(deviceInstanceId)) return false;
            uint devInst;
            int cr = CM_Locate_DevNode(out devInst, deviceInstanceId.Trim(), CM_LOCATE_DEVNODE_NORMAL);
            if (cr != CR_SUCCESS) return false;

            uint status, problem;
            if (CM_Get_DevNode_Status(out status, out problem, devInst, 0) != CR_SUCCESS)
            {
                return false;
            }
            return ((status & DN_STARTED) != 0) && (problem == 0);
        }

        /**
         * Verifikasi level kernel apakah symbolic link interface USB benar-benar aktif.
         * Menggunakan dwDesiredAccess = 0 agar TIDAK PERNAH memicu sharing conflict terhadap spoolsv.exe.
         */
        private static bool IsSymbolicDevicePresent(string symPath)
        {
            int err;
            return IsSymbolicDevicePresent(symPath, out err);
        }

        private static bool IsSymbolicDevicePresent(string symPath, out int lastError)
        {
            lastError = 0;
            if (string.IsNullOrEmpty(symPath)) return false;
            IntPtr h = CreateFileW(
                symPath,
                0,
                FILE_SHARE_READ | FILE_SHARE_WRITE,
                IntPtr.Zero,
                OPEN_EXISTING,
                0,
                IntPtr.Zero);

            if (h != IntPtr.Zero && h != INVALID_HANDLE_VALUE)
            {
                CloseHandle(h);
                return true;
            }

            int err = Marshal.GetLastWin32Error();
            lastError = err;
            if (err == ERROR_ACCESS_DENIED || err == ERROR_SHARING_VIOLATION)
            {
                return true;
            }
            return false;
        }

        private static bool TryReadUsbDeviceParameters(RegistryKey devKey, out int portNum, out string portDesc, out string serialNum)
        {
            portNum = -1;
            portDesc = "";
            serialNum = "";
            if (devKey == null) return false;

            using (RegistryKey paramKey = devKey.OpenSubKey(@"#\Device Parameters"))
            {
                if (paramKey != null)
                {
                    object pNumObj = paramKey.GetValue("Port Number");
                    if (pNumObj != null)
                    {
                        try { portNum = Convert.ToInt32(pNumObj); } catch { }
                    }
                    portDesc = (paramKey.GetValue("Port Description") as string) ?? "";
                    serialNum = (paramKey.GetValue("Serial Number") as string) ?? "";
                    return true;
                }
            }

            // Fallback: sebagian driver/versi Windows menyimpan Device Parameters di bawah subkey reference string lain
            try
            {
                foreach (string refName in devKey.GetSubKeyNames())
                {
                    if (string.IsNullOrEmpty(refName)) continue;
                    using (RegistryKey paramKey = devKey.OpenSubKey(refName + @"\Device Parameters"))
                    {
                        if (paramKey != null)
                        {
                            object pNumObj = paramKey.GetValue("Port Number");
                            if (pNumObj != null)
                            {
                                try { portNum = Convert.ToInt32(pNumObj); } catch { }
                            }
                            portDesc = (paramKey.GetValue("Port Description") as string) ?? "";
                            serialNum = (paramKey.GetValue("Serial Number") as string) ?? "";
                            return true;
                        }
                    }
                }
            }
            catch { }

            return false;
        }

        private static int ParseUsbPortNumber(string portName)
        {
            if (string.IsNullOrWhiteSpace(portName)) return -1;
            string p = portName.Trim();
            if (!p.StartsWith("USB", StringComparison.OrdinalIgnoreCase) || p.Length < 4) return -1;

            int idx = 3;
            while (idx < p.Length && char.IsWhiteSpace(p[idx])) idx++;
            int start = idx;
            while (idx < p.Length && char.IsDigit(p[idx])) idx++;
            if (idx == start) return -1;

            int num;
            if (int.TryParse(p.Substring(start, idx - start), out num) && num >= 0)
            {
                return num;
            }
            return -1;
        }

        private static List<UsbInterfaceCandidate> EnumerateUsbPrintInterfaces()
        {
            List<UsbInterfaceCandidate> list = new List<UsbInterfaceCandidate>();
            try
            {
                string regPath = @"SYSTEM\CurrentControlSet\Control\DeviceClasses\{28d78fad-5a12-11d1-ae5b-0000f803a8c2}";
                using (RegistryKey baseKey = Registry.LocalMachine.OpenSubKey(regPath))
                {
                    if (baseKey == null) return list;
                    foreach (string subName in baseKey.GetSubKeyNames())
                    {
                        using (RegistryKey devKey = baseKey.OpenSubKey(subName))
                        {
                            if (devKey == null) continue;
                            string devInstance = (devKey.GetValue("DeviceInstance") as string) ?? "";
                            string symPath = "";
                            if (subName.StartsWith("##?#", StringComparison.OrdinalIgnoreCase) ||
                                subName.StartsWith("##.#", StringComparison.OrdinalIgnoreCase))
                            {
                                symPath = @"\\?\" + subName.Substring(4);
                            }

                            int portNum = -1;
                            string portDesc = "";
                            string serialNum = "";
                            TryReadUsbDeviceParameters(devKey, out portNum, out portDesc, out serialNum);

                            bool started = IsDevNodeStarted(devInstance);
                            bool symOk = started;
                            if (started && !string.IsNullOrEmpty(symPath))
                            {
                                int symErr;
                                bool present = IsSymbolicDevicePresent(symPath, out symErr);
                                // Hanya anggap offline bila kernel eksplisit melaporkan interface hilang/terputus.
                                // Jika CM_Get_DevNode_Status sudah DN_STARTED (problem == 0), error non-disconnect
                                // (mis. ACL / format reference string) tidak boleh menandai printer ON sebagai Offline.
                                if (!present && IsDeviceDisconnectedWin32Error(symErr))
                                {
                                    symOk = false;
                                }
                            }

                            list.Add(new UsbInterfaceCandidate
                            {
                                SymbolicPath = symPath,
                                DeviceInstance = devInstance,
                                PortNumber = portNum,
                                PortDescription = portDesc,
                                SerialNumber = serialNum,
                                IsZebraVid = devInstance.IndexOf("VID_0A5F", StringComparison.OrdinalIgnoreCase) >= 0 ||
                                             subName.IndexOf("VID_0A5F", StringComparison.OrdinalIgnoreCase) >= 0,
                                IsOnline = started && symOk
                            });
                        }
                    }
                }
            }
            catch { }
            return list;
        }

        private static bool CheckTcpEndpointAlive(string host, int port, int timeoutMs)
        {
            if (string.IsNullOrWhiteSpace(host) || port <= 0) return true;
            try
            {
                using (TcpClient client = new TcpClient())
                {
                    IAsyncResult ar = client.BeginConnect(host.Trim(), port, null, null);
                    bool signaled = ar.AsyncWaitHandle.WaitOne(timeoutMs);
                    if (!signaled || !client.Connected)
                    {
                        return false;
                    }
                    try { client.EndConnect(ar); } catch { return false; }
                    return true;
                }
            }
            catch
            {
                return false;
            }
        }

        /**
         * Resolusi akurat status hardware fisik & jalur komunikasi langsung (USB symbolic path / TCP 9100)
         * untuk Zebra GK420t (ZDesigner v5/v8/v10) maupun printer lokal Windows lainnya.
         */
        private static PrinterHardwareInfo ResolvePrinterHardwareInfo(string printerName, string serverName, string driverName, string portName, bool hasActiveSpoolJobs = false)
        {
            PrinterHardwareInfo info = new PrinterHardwareInfo
            {
                IsOnline = true,
                IsZebra = IsZebraIdentifier(printerName, driverName, portName),
                UsbDevicePath = "",
                DeviceInstance = "",
                TcpHost = "",
                TcpPort = 0
            };

            string port = (portName ?? "").Trim();

            // Jika printer remote SMB (\\Server\Printer), evaluasi bergantung pada status spooler Windows
            if (!string.IsNullOrWhiteSpace(serverName) ||
                (!string.IsNullOrEmpty(printerName) && printerName.StartsWith(@"\\", StringComparison.OrdinalIgnoreCase)))
            {
                return info;
            }

            // 1. Cek PnPData spesifik printer di Registry Windows Print Spooler
            bool pnpFound = false;
            bool pnpOnline = true;
            string pnpDevInstanceId = "";
            try
            {
                if (!string.IsNullOrWhiteSpace(printerName))
                {
                    string pnpKeyPath = @"SYSTEM\CurrentControlSet\Control\Print\Printers\" + printerName.Trim() + @"\PnPData";
                    using (RegistryKey pnpKey = Registry.LocalMachine.OpenSubKey(pnpKeyPath))
                    {
                        if (pnpKey != null)
                        {
                            pnpDevInstanceId = (pnpKey.GetValue("DeviceInstanceId") as string) ?? "";
                            string hwId = (pnpKey.GetValue("HardwareID") as string) ?? "";
                            string mfg = (pnpKey.GetValue("Manufacturer") as string) ?? "";
                            if (IsZebraIdentifier(hwId, mfg, pnpDevInstanceId))
                            {
                                info.IsZebra = true;
                            }

                            if (!string.IsNullOrWhiteSpace(pnpDevInstanceId) &&
                                (pnpDevInstanceId.StartsWith("USB", StringComparison.OrdinalIgnoreCase) ||
                                 pnpDevInstanceId.StartsWith(@"SWD\PRINTENUM\", StringComparison.OrdinalIgnoreCase)))
                            {
                                pnpFound = true;
                                pnpOnline = IsDevNodeStarted(pnpDevInstanceId);
                                info.DeviceInstance = pnpDevInstanceId;
                            }
                        }
                    }
                }
            }
            catch { }

            bool isVirtualPort = port.Equals("PORTPROMPT:", StringComparison.OrdinalIgnoreCase) ||
                                 port.Equals("FILE:", StringComparison.OrdinalIgnoreCase) ||
                                 port.Equals("nul:", StringComparison.OrdinalIgnoreCase) ||
                                 port.StartsWith("SHRFAX", StringComparison.OrdinalIgnoreCase);

            // 1b. Cek Standard TCP/IP Port LEBIH DULU (sebelum fallback USB Tier 3)
            // agar printer Zebra jaringan dengan nama port non-"IP_" (mis. "192.168.1.50" / "Zebra_LAN")
            // tidak salah dicocokkan ke entry USB lama yang sudah dicabut.
            if (!isVirtualPort && !string.IsNullOrEmpty(port) &&
                !port.StartsWith("USB", StringComparison.OrdinalIgnoreCase) &&
                !port.StartsWith("WSD-", StringComparison.OrdinalIgnoreCase))
            {
                try
                {
                    string tcpReg = @"SYSTEM\CurrentControlSet\Control\Print\Monitors\Standard TCP/IP Port\Ports\" + port;
                    using (RegistryKey tcpKey = Registry.LocalMachine.OpenSubKey(tcpReg))
                    {
                        if (tcpKey != null)
                        {
                            string host = (tcpKey.GetValue("IPAddress") as string) ?? "";
                            if (string.IsNullOrWhiteSpace(host))
                            {
                                host = (tcpKey.GetValue("HostName") as string) ?? "";
                            }
                            int tcpPort = 9100;
                            object pObj = tcpKey.GetValue("PortNumber");
                            if (pObj != null)
                            {
                                try { tcpPort = Convert.ToInt32(pObj); } catch { }
                            }
                            if (!string.IsNullOrWhiteSpace(host))
                            {
                                info.TcpHost = host.Trim();
                                info.TcpPort = tcpPort > 0 ? tcpPort : 9100;
                                // Jika spooler sedang memiliki job aktif pada port 9100, port mungkin sibuk (single-socket printer),
                                // sehingga kegagalan koneksi paralel tidak boleh dianggap offline selama spooler tidak melaporkan offline.
                                info.IsOnline = hasActiveSpoolJobs ? true : CheckTcpEndpointAlive(info.TcpHost, info.TcpPort, 1000);
                                return info;
                            }
                        }
                    }
                }
                catch { }
            }

            // 1c. Cek WSD Port lebih dulu (cocokkan PnPData DeviceInstanceId maupun SWD\PRINTENUM\<port>)
            if (port.StartsWith("WSD-", StringComparison.OrdinalIgnoreCase))
            {
                bool wsdOnline = (pnpFound && pnpOnline) || IsDevNodeStarted(@"SWD\PRINTENUM\" + port);
                info.IsOnline = wsdOnline;
                return info;
            }

            // 2. Cocokkan dengan interface fisik GUID_DEVINTERFACE_USBPRINT ({28d78fad-5a12-11d1-ae5b-0000f803a8c2})
            int usbPortNum = ParseUsbPortNumber(port);
            List<UsbInterfaceCandidate> allUsb = EnumerateUsbPrintInterfaces();
            List<UsbInterfaceCandidate> matchedUsb = new List<UsbInterfaceCandidate>();

            // Tier 1: Cocokkan berdasarkan Serial Number di PortName (ZDesigner v8/v10)
            if (!string.IsNullOrEmpty(port))
            {
                foreach (UsbInterfaceCandidate c in allUsb)
                {
                    if (!string.IsNullOrEmpty(c.SerialNumber) && c.SerialNumber.Length >= 4 &&
                        port.IndexOf(c.SerialNumber, StringComparison.OrdinalIgnoreCase) >= 0)
                    {
                        matchedUsb.Add(c);
                    }
                }
            }

            // Tier 2: Cocokkan berdasarkan nomor port USB (misal USB001 -> Port Number 1) dengan disambiguasi brand
            if (matchedUsb.Count == 0 && usbPortNum >= 0)
            {
                List<UsbInterfaceCandidate> samePort = new List<UsbInterfaceCandidate>();
                foreach (UsbInterfaceCandidate c in allUsb)
                {
                    if (c.PortNumber == usbPortNum)
                    {
                        samePort.Add(c);
                    }
                }

                if (info.IsZebra)
                {
                    foreach (UsbInterfaceCandidate c in samePort)
                    {
                        if (c.IsZebraVid || IsZebraIdentifier(c.PortDescription, c.DeviceInstance, ""))
                        {
                            matchedUsb.Add(c);
                        }
                    }
                }

                if (matchedUsb.Count == 0)
                {
                    foreach (UsbInterfaceCandidate c in samePort)
                    {
                        if (!info.IsZebra && c.IsZebraVid && samePort.Count > 1) continue;
                        matchedUsb.Add(c);
                    }
                }
            }

            // Tier 3: Jika printer adalah Zebra pada custom port monitor (bukan TCP/IP, WSD, COM/LPT, maupun virtual)
            bool isSerialOrParallel = port.StartsWith("COM", StringComparison.OrdinalIgnoreCase) ||
                                      port.StartsWith("LPT", StringComparison.OrdinalIgnoreCase);

            if (matchedUsb.Count == 0 && info.IsZebra && !isVirtualPort && !isSerialOrParallel &&
                !port.StartsWith("IP_", StringComparison.OrdinalIgnoreCase) &&
                !port.StartsWith("WSD-", StringComparison.OrdinalIgnoreCase))
            {
                foreach (UsbInterfaceCandidate c in allUsb)
                {
                    if (c.IsZebraVid)
                    {
                        matchedUsb.Add(c);
                    }
                }
            }

            if (matchedUsb.Count > 0)
            {
                UsbInterfaceCandidate onlineCand = null;
                foreach (UsbInterfaceCandidate c in matchedUsb)
                {
                    if (c.IsZebraVid) info.IsZebra = true;
                    if (c.IsOnline && onlineCand == null)
                    {
                        onlineCand = c;
                    }
                }

                // Jika interface USB fisik yang cocok benar-benar online/DN_STARTED,
                // utamakan fakta hardware live tersebut — jangan ditimpa oleh PnPData\DeviceInstanceId stale/phantom
                // (mis. akibat pindah port USB, USB hub, atau update driver ZDesigner v5/v8/v10).
                if (onlineCand != null)
                {
                    info.IsOnline = true;
                    info.UsbDevicePath = onlineCand.SymbolicPath;
                    if (string.IsNullOrEmpty(info.DeviceInstance) || !pnpOnline)
                    {
                        info.DeviceInstance = onlineCand.DeviceInstance;
                    }
                }
                else
                {
                    info.IsOnline = false;
                }
                return info;
            }

            if (pnpFound && !pnpOnline)
            {
                info.IsOnline = false;
                return info;
            }

            return info;
        }

        private static bool IsDeviceDisconnectedWin32Error(int err)
        {
            return err == ERROR_FILE_NOT_FOUND ||
                   err == ERROR_PATH_NOT_FOUND ||
                   err == ERROR_BAD_COMMAND ||
                   err == ERROR_GEN_FAILURE ||
                   err == ERROR_DEV_NOT_EXIST ||
                   err == ERROR_DEVICE_NOT_CONNECTED;
        }

        private static bool OverlappedWriteBytes(IntPtr hDevice, byte[] data, int timeoutMs)
        {
            if (hDevice == IntPtr.Zero || hDevice == INVALID_HANDLE_VALUE || data == null || data.Length == 0)
                return false;

            IntPtr hEvent = CreateEventW(IntPtr.Zero, true, false, null);
            if (hEvent == IntPtr.Zero) return false;

            int ovSize = Marshal.SizeOf(typeof(OVERLAPPED));
            IntPtr pOv = Marshal.AllocHGlobal(ovSize);
            IntPtr pBuf = Marshal.AllocHGlobal(data.Length);

            try
            {
                for (int i = 0; i < ovSize; i++) Marshal.WriteByte(pOv, i, 0);
                OVERLAPPED ov = new OVERLAPPED { hEvent = hEvent };
                Marshal.StructureToPtr(ov, pOv, false);
                Marshal.Copy(data, 0, pBuf, data.Length);

                uint written = 0;
                bool ok = WriteFile(hDevice, pBuf, (uint)data.Length, out written, pOv);
                if (!ok)
                {
                    int err = Marshal.GetLastWin32Error();
                    if (err != ERROR_IO_PENDING) return false;

                    uint w = WaitForSingleObject(hEvent, (uint)Math.Max(10, timeoutMs));
                    if (w != WAIT_OBJECT_0)
                    {
                        CancelIo(hDevice);
                        uint dummy;
                        GetOverlappedResult(hDevice, pOv, out dummy, true);
                        return false;
                    }
                    if (!GetOverlappedResult(hDevice, pOv, out written, false))
                    {
                        return false;
                    }
                }
                return written > 0;
            }
            finally
            {
                Marshal.FreeHGlobal(pBuf);
                Marshal.FreeHGlobal(pOv);
                CloseHandle(hEvent);
            }
        }

        private static byte[] OverlappedReadBytes(IntPtr hDevice, int maxBytes, int timeoutMs)
        {
            if (hDevice == IntPtr.Zero || hDevice == INVALID_HANDLE_VALUE || maxBytes <= 0)
                return null;

            IntPtr hEvent = CreateEventW(IntPtr.Zero, true, false, null);
            if (hEvent == IntPtr.Zero) return null;

            int ovSize = Marshal.SizeOf(typeof(OVERLAPPED));
            IntPtr pOv = Marshal.AllocHGlobal(ovSize);
            IntPtr pBuf = Marshal.AllocHGlobal(maxBytes);

            try
            {
                for (int i = 0; i < ovSize; i++) Marshal.WriteByte(pOv, i, 0);
                OVERLAPPED ov = new OVERLAPPED { hEvent = hEvent };
                Marshal.StructureToPtr(ov, pOv, false);

                uint readCount = 0;
                bool ok = ReadFile(hDevice, pBuf, (uint)maxBytes, out readCount, pOv);
                if (!ok)
                {
                    int err = Marshal.GetLastWin32Error();
                    if (err != ERROR_IO_PENDING) return null;

                    uint w = WaitForSingleObject(hEvent, (uint)Math.Max(5, timeoutMs));
                    if (w != WAIT_OBJECT_0)
                    {
                        CancelIo(hDevice);
                        uint dummy = 0;
                        if (GetOverlappedResult(hDevice, pOv, out dummy, true) && dummy > 0)
                        {
                            byte[] raced = new byte[dummy];
                            Marshal.Copy(pBuf, raced, 0, (int)dummy);
                            return raced;
                        }
                        return null;
                    }
                    if (!GetOverlappedResult(hDevice, pOv, out readCount, false))
                    {
                        return null;
                    }
                }

                if (readCount == 0) return new byte[0];
                byte[] result = new byte[readCount];
                Marshal.Copy(pBuf, result, 0, (int)readCount);
                return result;
            }
            finally
            {
                Marshal.FreeHGlobal(pBuf);
                Marshal.FreeHGlobal(pOv);
                CloseHandle(hEvent);
            }
        }

        private static bool IsAsciiDigits(string s)
        {
            if (string.IsNullOrEmpty(s)) return false;
            for (int i = 0; i < s.Length; i++)
            {
                if (s[i] < '0' || s[i] > '9') return false;
            }
            return true;
        }

        private static bool IsBinaryFlag(string s)
        {
            return s == "0" || s == "1";
        }

        private static string[] TrimSplitCommaParts(string frame)
        {
            if (string.IsNullOrEmpty(frame)) return new string[0];
            string[] raw = frame.Split(',');
            for (int i = 0; i < raw.Length; i++)
            {
                raw[i] = raw[i].Trim();
            }
            return raw;
        }

        private static bool IsZebraHsFrame1(string[] parts)
        {
            if (parts == null || parts.Length < 11) return false;
            return parts[0].Length == 3 && IsAsciiDigits(parts[0]) &&
                   IsBinaryFlag(parts[1]) &&
                   IsBinaryFlag(parts[2]) &&
                   parts[3].Length == 4 && IsAsciiDigits(parts[3]) &&
                   parts[4].Length == 3 && IsAsciiDigits(parts[4]) &&
                   IsBinaryFlag(parts[5]) &&
                   IsBinaryFlag(parts[6]) &&
                   IsBinaryFlag(parts[7]) &&
                   parts[8].Length == 3 && IsAsciiDigits(parts[8]) &&
                   IsBinaryFlag(parts[9]) &&
                   IsBinaryFlag(parts[10]) &&
                   (parts.Length < 12 || IsBinaryFlag(parts[11]));
        }

        private static bool IsZebraHsFrame2(string[] parts)
        {
            if (parts == null || parts.Length < 11) return false;
            return parts[0].Length == 3 && IsAsciiDigits(parts[0]) &&
                   IsAsciiDigits(parts[1]) &&
                   IsBinaryFlag(parts[2]) &&
                   IsBinaryFlag(parts[3]) &&
                   IsBinaryFlag(parts[4]) &&
                   parts[5].Length == 1 && IsAsciiDigits(parts[5]) &&
                   parts[6].Length == 1 && IsAsciiDigits(parts[6]) &&
                   IsBinaryFlag(parts[7]) &&
                   parts[8].Length == 8 && IsAsciiDigits(parts[8]) &&
                   IsBinaryFlag(parts[9]) &&
                   parts[10].Length == 3 && IsAsciiDigits(parts[10]);
        }

        private static ZebraHsStatus ParseZebraHsResponse(string raw)
        {
            ZebraHsStatus st = new ZebraHsStatus();
            if (string.IsNullOrEmpty(raw)) return st;

            List<string> frames = new List<string>();
            int searchIdx = 0;
            while (searchIdx < raw.Length)
            {
                int stx = raw.IndexOf('\x02', searchIdx);
                if (stx < 0) break;
                int etx = raw.IndexOf('\x03', stx + 1);
                if (etx < 0) break;

                // Jika ada STX tambahan di antara stx..etx (karena ETX sebelumnya hilang), ambil STX paling akhir
                int innerStx = raw.IndexOf('\x02', stx + 1);
                while (innerStx >= 0 && innerStx < etx)
                {
                    stx = innerStx;
                    innerStx = raw.IndexOf('\x02', stx + 1);
                }

                frames.Add(raw.Substring(stx + 1, etx - stx - 1).Trim());
                searchIdx = etx + 1;
            }

            // Ambil pasangan Frame 1 terbaru dan Frame 2 setelahnya agar sisa frame lama tidak tercampur
            string[] p0 = null;
            string[] p1 = null;
            int p0Index = -1;
            for (int i = frames.Count - 1; i >= 0; i--)
            {
                string[] parts = TrimSplitCommaParts(frames[i]);
                if (IsZebraHsFrame1(parts))
                {
                    p0 = parts;
                    p0Index = i;
                    break;
                }
            }

            if (p0Index >= 0)
            {
                for (int j = p0Index + 1; j < frames.Count; j++)
                {
                    string[] parts = TrimSplitCommaParts(frames[j]);
                    if (IsZebraHsFrame2(parts))
                    {
                        p1 = parts;
                        break;
                    }
                }
            }

            if (p0 != null)
            {
                st.Valid = true;
                st.PaperOut = (p0[1] == "1");
                st.Paused = (p0[2] == "1");
                int fmtCount;
                if (int.TryParse(p0[4], out fmtCount) && fmtCount >= 0)
                {
                    st.FormatsInBuffer = fmtCount;
                }
                st.BufferFull = (p0[5] == "1");
                st.PartialFormat = (p0[7] == "1");
                st.OverTemp = (p0.Length >= 12 && p0[11] == "1");
            }

            if (p1 != null)
            {
                st.HeadUp = (p1[2] == "1");
                // Ribbon Out hanya relevan jika printer aktif dalam mode Thermal Transfer (q == "1")
                bool thermalTransferMode = (p1[4] == "1");
                st.RibbonOut = thermalTransferMode && (p1[3] == "1");
            }

            return st;
        }

        private static bool ParseZebraHqesErrorStatus(string raw, out bool hasError, out bool hasMediaOut, out bool hasRibbonOut, out bool hasHeadOpen)
        {
            hasError = false;
            hasMediaOut = false;
            hasRibbonOut = false;
            hasHeadOpen = false;
            if (string.IsNullOrEmpty(raw)) return false;

            string[] lines = raw.Replace("\x02", "").Replace("\x03", "").Split(new char[] { '\r', '\n' }, StringSplitOptions.RemoveEmptyEntries);
            for (int i = 0; i < lines.Length; i++)
            {
                string line = lines[i].Trim();
                if (!line.StartsWith("ERRORS:", StringComparison.OrdinalIgnoreCase)) continue;

                string rest = line.Substring(7).Trim();
                string[] tokens = rest.Split(new char[] { ' ', '\t' }, StringSplitOptions.RemoveEmptyEntries);
                if (tokens.Length >= 3)
                {
                    string flagTok = tokens[0].Trim();
                    string g2Hex = tokens[1].Trim();
                    string g1Hex = tokens[2].Trim();
                    uint g2Val, g1Val;
                    if ((flagTok == "0" || flagTok == "1") &&
                        uint.TryParse(g2Hex, System.Globalization.NumberStyles.HexNumber, System.Globalization.CultureInfo.InvariantCulture, out g2Val) &&
                        uint.TryParse(g1Hex, System.Globalization.NumberStyles.HexNumber, System.Globalization.CultureInfo.InvariantCulture, out g1Val))
                    {
                        hasMediaOut = (g1Val & 0x00000001u) != 0;
                        hasRibbonOut = (g1Val & 0x00000002u) != 0;
                        hasHeadOpen = (g1Val & 0x00000004u) != 0;
                        hasError = (flagTok == "1") || (g1Val != 0) || (g2Val != 0);
                        return true;
                    }
                }
            }
            return false;
        }

        private static void DrainUsbReadBuffer(IntPtr hUsb, int maxTotalMs)
        {
            Stopwatch sw = Stopwatch.StartNew();
            while (sw.ElapsedMilliseconds < maxTotalMs)
            {
                byte[] junk = OverlappedReadBytes(hUsb, 512, 8);
                if (junk == null || junk.Length == 0) break;
            }
        }

        private static string SendAndReceiveUsbQuery(IntPtr hUsb, byte[] queryCmd, int totalReadMs, int targetEtxCount)
        {
            if (!OverlappedWriteBytes(hUsb, queryCmd, 140))
            {
                return "";
            }

            StringBuilder sb = new StringBuilder();
            Stopwatch sw = Stopwatch.StartNew();
            Stopwatch sinceLastByte = new Stopwatch();
            int etxCount = 0;

            while (sw.ElapsedMilliseconds < totalReadMs && etxCount < targetEtxCount)
            {
                int remain = totalReadMs - (int)sw.ElapsedMilliseconds;
                if (remain < 8) break;

                byte[] chunk = OverlappedReadBytes(hUsb, 512, Math.Min(65, remain));
                if (chunk == null || chunk.Length == 0)
                {
                    if (sb.Length > 0 && sinceLastByte.IsRunning && sinceLastByte.ElapsedMilliseconds >= 45)
                    {
                        break;
                    }
                    continue;
                }

                sinceLastByte.Restart();
                string s = Encoding.ASCII.GetString(chunk);
                sb.Append(s);
                for (int i = 0; i < s.Length; i++)
                {
                    if (s[i] == '\x03') etxCount++;
                }
            }

            return sb.ToString();
        }

        /**
         * Membaca status real-time langsung dari CPU printer Zebra GK420t menggunakan perintah ZPL ~HS
         * (mendeteksi tombol Pause fisik, Cover/Head terbuka, Paper Out, Ribbon Out, dan sisa label di RAM).
         */
        private static ZebraHsStatus QueryZebraHardwareStatus(PrinterHardwareInfo hw, bool hasActiveSpoolJobs, out bool connectionLost)
        {
            connectionLost = false;
            ZebraHsStatus empty = new ZebraHsStatus();
            if (hw == null || !hw.IsZebra) return empty;

            // Jalur 1: Direct USB Symbolic Interface (\\?\USB#VID_0A5F...#{28d78fad-...})
            if (!string.IsNullOrEmpty(hw.UsbDevicePath))
            {
                IntPtr hUsb = CreateFileW(
                    hw.UsbDevicePath,
                    GENERIC_READ | GENERIC_WRITE,
                    FILE_SHARE_READ | FILE_SHARE_WRITE,
                    IntPtr.Zero,
                    OPEN_EXISTING,
                    FILE_FLAG_OVERLAPPED,
                    IntPtr.Zero);

                if (hUsb == IntPtr.Zero || hUsb == INVALID_HANDLE_VALUE)
                {
                    int err = Marshal.GetLastWin32Error();
                    if (IsDeviceDisconnectedWin32Error(err) && !IsSymbolicDevicePresent(hw.UsbDevicePath))
                    {
                        connectionLost = true;
                    }
                    return empty;
                }

                try
                {
                    // Kuras tuntas sisa byte lama sebelum mengirim ~HS agar frame tidak tercampur
                    Thread.Sleep(55);
                    DrainUsbReadBuffer(hUsb, 28);

                    string raw = SendAndReceiveUsbQuery(hUsb, Encoding.ASCII.GetBytes("~HS\r\n"), 200, 3);
                    ZebraHsStatus parsed = ParseZebraHsResponse(raw);
                    if (parsed.Valid) return parsed;

                    // Fallback ke prefix DLE (0x10) hanya jika printer tidak merespons sama sekali dengan '~'
                    if (raw.IndexOf('\x02') < 0)
                    {
                        DrainUsbReadBuffer(hUsb, 20);
                        string rawAlt = SendAndReceiveUsbQuery(hUsb, new byte[] { 0x10, (byte)'H', (byte)'S', 0x0D, 0x0A }, 140, 3);
                        return ParseZebraHsResponse(rawAlt);
                    }
                    return empty;
                }
                finally
                {
                    CloseHandle(hUsb);
                }
            }

            // Jalur 2: Zebra Ethernet / Standard TCP/IP Port (9100)
            if (!string.IsNullOrEmpty(hw.TcpHost) && hw.TcpPort > 0)
            {
                try
                {
                    using (TcpClient client = new TcpClient())
                    {
                        IAsyncResult ar = client.BeginConnect(hw.TcpHost, hw.TcpPort, null, null);
                        if (!ar.AsyncWaitHandle.WaitOne(250) || !client.Connected)
                        {
                            if (!hasActiveSpoolJobs)
                            {
                                Thread.Sleep(120);
                                if (!CheckTcpEndpointAlive(hw.TcpHost, hw.TcpPort, 280))
                                {
                                    connectionLost = true;
                                }
                            }
                            return empty;
                        }
                        client.EndConnect(ar);
                        client.SendTimeout = 200;
                        client.ReceiveTimeout = 200;
                        using (NetworkStream ns = client.GetStream())
                        {
                            byte[] cmd = Encoding.ASCII.GetBytes("~HS\r\n");
                            ns.Write(cmd, 0, cmd.Length);
                            StringBuilder sb = new StringBuilder();
                            byte[] buf = new byte[512];
                            Stopwatch sw = Stopwatch.StartNew();
                            int etxCount = 0;
                            while (sw.ElapsedMilliseconds < 220 && etxCount < 3)
                            {
                                int r = ns.Read(buf, 0, buf.Length);
                                if (r <= 0) break;
                                string s = Encoding.ASCII.GetString(buf, 0, r);
                                sb.Append(s);
                                for (int i = 0; i < s.Length; i++)
                                {
                                    if (s[i] == '\x03') etxCount++;
                                }
                            }
                            if (sb.Length > 0)
                            {
                                return ParseZebraHsResponse(sb.ToString());
                            }
                        }
                    }
                }
                catch { }
            }

            return empty;
        }

        private static bool QueryZebraErrorStatus(PrinterHardwareInfo hw, out bool hasError, out bool hasMediaOut, out bool hasRibbonOut, out bool hasHeadOpen)
        {
            hasError = false;
            hasMediaOut = false;
            hasRibbonOut = false;
            hasHeadOpen = false;
            if (hw == null || !hw.IsZebra) return false;

            if (!string.IsNullOrEmpty(hw.UsbDevicePath))
            {
                IntPtr hUsb = CreateFileW(
                    hw.UsbDevicePath,
                    GENERIC_READ | GENERIC_WRITE,
                    FILE_SHARE_READ | FILE_SHARE_WRITE,
                    IntPtr.Zero,
                    OPEN_EXISTING,
                    FILE_FLAG_OVERLAPPED,
                    IntPtr.Zero);

                if (hUsb == IntPtr.Zero || hUsb == INVALID_HANDLE_VALUE) return false;

                try
                {
                    DrainUsbReadBuffer(hUsb, 20);
                    string raw = SendAndReceiveUsbQuery(hUsb, Encoding.ASCII.GetBytes("~HQES\r\n"), 160, 1);
                    return ParseZebraHqesErrorStatus(raw, out hasError, out hasMediaOut, out hasRibbonOut, out hasHeadOpen);
                }
                finally
                {
                    CloseHandle(hUsb);
                }
            }

            if (!string.IsNullOrEmpty(hw.TcpHost) && hw.TcpPort > 0)
            {
                try
                {
                    using (TcpClient client = new TcpClient())
                    {
                        IAsyncResult ar = client.BeginConnect(hw.TcpHost, hw.TcpPort, null, null);
                        if (!ar.AsyncWaitHandle.WaitOne(220) || !client.Connected) return false;
                        client.EndConnect(ar);
                        client.SendTimeout = 180;
                        client.ReceiveTimeout = 180;
                        using (NetworkStream ns = client.GetStream())
                        {
                            byte[] cmd = Encoding.ASCII.GetBytes("~HQES\r\n");
                            ns.Write(cmd, 0, cmd.Length);
                            byte[] buf = new byte[512];
                            int r = ns.Read(buf, 0, buf.Length);
                            if (r > 0)
                            {
                                return ParseZebraHqesErrorStatus(Encoding.ASCII.GetString(buf, 0, r), out hasError, out hasMediaOut, out hasRibbonOut, out hasHeadOpen);
                            }
                        }
                    }
                }
                catch { }
            }

            return false;
        }

        private static bool SendRawPrinterBytes(string printerName, byte[] payload, int timeoutMs)
        {
            if (string.IsNullOrWhiteSpace(printerName) || payload == null || payload.Length == 0)
                return false;

            Task<bool> t = Task.Run(() =>
            {
                IntPtr hPrn;
                if (!OpenPrinterReadOnly(printerName, out hPrn)) return false;
                try
                {
                    DOC_INFO_1W di = new DOC_INFO_1W
                    {
                        pDocName = "Zebra Safety Buffer Clear",
                        pOutputFile = null,
                        pDatatype = "RAW"
                    };
                    if (StartDocPrinterW(hPrn, 1, ref di) == 0) return false;
                    try
                    {
                        if (StartPagePrinter(hPrn))
                        {
                            try
                            {
                                uint written;
                                return WritePrinter(hPrn, payload, (uint)payload.Length, out written) && written > 0;
                            }
                            finally
                            {
                                EndPagePrinter(hPrn);
                            }
                        }
                    }
                    finally
                    {
                        EndDocPrinter(hPrn);
                    }
                }
                finally
                {
                    ClosePrinter(hPrn);
                }
                return false;
            });

            try
            {
                return t.Wait(timeoutMs) && t.Result;
            }
            catch
            {
                return false;
            }
        }

        /**
         * Mengosongkan paksa seluruh sisa format label di dalam RAM 4MB printer Zebra GK420t (~JA)
         * sehingga meskipun operator menekan tombol Pause lagi untuk meresume printer, TIDAK ADA label sisa yang keluar.
         */
        private static bool CancelZebraHardwareBuffer(string printerName, PrinterHardwareInfo hw)
        {
            if (hw == null || !hw.IsZebra || !hw.IsOnline) return false;

            // Urutan payload menangani baik prefix standar '~' (0x7E) maupun prefix ZDesigner DLE (0x10), lalu mereset ke '~'
            byte[] cancelPayload = Encoding.ASCII.GetBytes("\r\n~JA\r\n\u0010JA\r\n\u0010CT~~CT~\r\n~JA\r\n");

            if (!string.IsNullOrEmpty(hw.UsbDevicePath))
            {
                for (int attempt = 0; attempt < 4; attempt++)
                {
                    IntPtr hUsb = CreateFileW(
                        hw.UsbDevicePath,
                        GENERIC_READ | GENERIC_WRITE,
                        FILE_SHARE_READ | FILE_SHARE_WRITE,
                        IntPtr.Zero,
                        OPEN_EXISTING,
                        FILE_FLAG_OVERLAPPED,
                        IntPtr.Zero);

                    if (hUsb != IntPtr.Zero && hUsb != INVALID_HANDLE_VALUE)
                    {
                        bool wrote = false;
                        try
                        {
                            wrote = OverlappedWriteBytes(hUsb, cancelPayload, 220);
                            if (wrote)
                            {
                                Thread.Sleep(25);
                                OverlappedWriteBytes(hUsb, Encoding.ASCII.GetBytes("~JA\r\n"), 120);
                            }
                        }
                        finally
                        {
                            CloseHandle(hUsb);
                        }
                        if (wrote) return true;
                    }

                    Thread.Sleep(45);
                }
            }

            if (!string.IsNullOrEmpty(hw.TcpHost) && hw.TcpPort > 0)
            {
                try
                {
                    using (TcpClient client = new TcpClient())
                    {
                        IAsyncResult ar = client.BeginConnect(hw.TcpHost, hw.TcpPort, null, null);
                        if (ar.AsyncWaitHandle.WaitOne(250) && client.Connected)
                        {
                            client.EndConnect(ar);
                            client.SendTimeout = 250;
                            using (NetworkStream ns = client.GetStream())
                            {
                                ns.Write(cancelPayload, 0, cancelPayload.Length);
                                ns.Flush();
                                return true;
                            }
                        }
                    }
                }
                catch { }
            }

            return SendRawPrinterBytes(printerName, cancelPayload, 550);
        }

        private static bool IsOurAppPrintJob(string docName)
        {
            if (string.IsNullOrEmpty(docName)) return false;
            return docName.IndexOf("PCB Barcode Print", StringComparison.OrdinalIgnoreCase) >= 0 ||
                   docName.IndexOf("PCBBarcodePrint", StringComparison.OrdinalIgnoreCase) >= 0 ||
                   docName.IndexOf("Cetak Barcode", StringComparison.OrdinalIgnoreCase) >= 0;
        }

        private static List<JOB_INFO_1> GetSpoolerJobs(IntPtr hPrinter, out int foreignActiveJobs)
        {
            foreignActiveJobs = 0;
            List<JOB_INFO_1> list = new List<JOB_INFO_1>();
            if (hPrinter == IntPtr.Zero) return list;

            uint needed = 0, returned = 0;
            EnumJobs(hPrinter, 0, 100, 1, IntPtr.Zero, 0, out needed, out returned);
            if (needed == 0) return list;

            IntPtr pBuf = Marshal.AllocHGlobal((int)needed);
            try
            {
                if (EnumJobs(hPrinter, 0, 100, 1, pBuf, needed, out needed, out returned))
                {
                    int sz = Marshal.SizeOf(typeof(JOB_INFO_1));
                    for (int i = 0; i < returned; i++)
                    {
                        IntPtr pCur = new IntPtr(pBuf.ToInt64() + (i * sz));
                        JOB_INFO_1 ji = (JOB_INFO_1)Marshal.PtrToStructure(pCur, typeof(JOB_INFO_1));
                        if ((ji.Status & (JOB_STATUS_DELETED | JOB_STATUS_DELETING)) == 0)
                        {
                            if (IsOurAppPrintJob(ji.pDocument))
                            {
                                list.Add(ji);
                            }
                            else
                            {
                                foreignActiveJobs++;
                            }
                        }
                    }
                }
            }
            finally
            {
                Marshal.FreeHGlobal(pBuf);
            }
            return list;
        }

        private static int PurgeOurJobsByName(string printerName, out string cancelledJobNames)
        {
            cancelledJobNames = "";
            IntPtr hAdmin;
            bool hasAdm;
            if (!OpenPrinterAdmin(printerName, out hAdmin, out hasAdm))
            {
                return 0;
            }

            try
            {
                int foreignJobs;
                List<JOB_INFO_1> jobs = GetSpoolerJobs(hAdmin, out foreignJobs);
                List<string> docNames = new List<string>();
                int cancelled = 0;

                foreach (JOB_INFO_1 ji in jobs)
                {
                    bool ok = SetJob(hAdmin, ji.JobId, 0, IntPtr.Zero, JOB_CONTROL_CANCEL);
                    if (!ok)
                    {
                        SetJob(hAdmin, ji.JobId, 0, IntPtr.Zero, JOB_CONTROL_DELETE);
                    }
                    else
                    {
                        SetJob(hAdmin, ji.JobId, 0, IntPtr.Zero, JOB_CONTROL_DELETE);
                    }
                    cancelled++;
                    string doc = string.IsNullOrEmpty(ji.pDocument) ? ("Job #" + ji.JobId) : (ji.pDocument + " (#" + ji.JobId + ")");
                    docNames.Add(doc);
                }

                // Jika seluruh job pada antrean adalah milik software ini, panggil PRINTER_CONTROL_PURGE
                // agar port monitor USB segera memutus write yang tertahan tanpa meninggalkan status "Deleting - Printing".
                if (cancelled > 0 && foreignJobs == 0 && hasAdm)
                {
                    SetPrinter(hAdmin, 0, IntPtr.Zero, PRINTER_CONTROL_PURGE);
                }

                cancelledJobNames = string.Join(", ", docNames.ToArray());
                return cancelled;
            }
            finally
            {
                ClosePrinter(hAdmin);
            }
        }

        private static SafetyEvaluation ApplyOfflineEvaluation(SafetyEvaluation eval, string printerName, bool shouldEnforce, string reason)
        {
            eval.IsOnline = false;
            if (shouldEnforce)
            {
                string jobNames;
                int purged = PurgeOurJobsByName(printerName, out jobNames);
                ClearJobTrackerFile();
                eval.Triggered = true;
                eval.SafetyCode = "PRINTER_OFFLINE";
                eval.SafetyTitle = "PRINTER MATI / TIDAK TERDETEKSI — JOB PRINT DI-CANCEL OTOMATIS";
                eval.Reason = reason;
                eval.CancelledJobs = Math.Max(1, purged);
                eval.CancelledJobNames = string.IsNullOrEmpty(jobNames) ? "PCB Barcode Print (Commanded Job)" : jobNames;
            }
            return eval;
        }

        private static SafetyEvaluation ApplyPausedOrStoppedEvaluation(
            SafetyEvaluation eval,
            string printerName,
            PrinterHardwareInfo hw,
            string reason,
            bool shouldEnforce)
        {
            eval.IsPaused = true;
            if (!shouldEnforce && eval.BufferFormats <= 0)
            {
                return eval;
            }

            string jobNames;
            int purged = PurgeOurJobsByName(printerName, out jobNames);
            CancelZebraHardwareBuffer(printerName, hw);
            ClearJobTrackerFile();

            int totalTerminated = Math.Max(1, purged);
            string bufInfo = eval.BufferFormats > 0
                ? (" (" + eval.BufferFormats + " antrean format di memori internal printer ikut dihapus bersih)")
                : "";

            eval.Triggered = true;
            eval.SafetyCode = "PRINTER_PAUSED_OR_STOPPED";
            eval.SafetyTitle = "PRINT TERHENTI (TOMBOL START/PAUSE PRINTER) — JOB DI-CANCEL OTOMATIS";
            eval.Reason = reason + " pada printer '" + printerName + "'" + bufInfo + ". Seluruh job print di Windows Spooler maupun buffer memori internal printer telah di-cancel otomatis agar tidak terjadi duplikasi atau loncatan nomor seri barcode.";
            eval.CancelledJobs = totalTerminated;
            eval.CancelledJobNames = string.IsNullOrEmpty(jobNames)
                ? (eval.BufferFormats > 0 ? ("PCB Barcode Print (" + eval.BufferFormats + " label di buffer printer dihapus)") : "PCB Barcode Print (Commanded Job)")
                : jobNames;
            eval.BufferFormats = 0;
            return eval;
        }

        private static ZebraHsStatus ConfirmZebraFaultStatus(PrinterHardwareInfo hw, ZebraHsStatus first, bool hasActiveSpoolJobs, out bool connectionLost)
        {
            connectionLost = false;
            bool firstSensorFault = first.HeadUp || first.PaperOut || first.RibbonOut || first.OverTemp;
            Thread.Sleep(220);

            ZebraHsStatus confirm = QueryZebraHardwareStatus(hw, hasActiveSpoolJobs, out connectionLost);
            if (connectionLost) return confirm;

            ZebraHsStatus result = first;
            if (confirm.Valid)
            {
                result = confirm;
            }
            else
            {
                // Jika ~HS kedua timeout: untuk Pause murni coba satu kali lagi (printer Pause tetap merespons ~HS).
                // Untuk HeadUp/PaperOut/RibbonOut/OverTemp, cek ~HQES (printer Zebra bisa menghentikan respons ~HS saat error keras).
                bool hqesErr = false, hqesMedia = false, hqesRibbon = false, hqesHead = false;
                bool hqesValid = firstSensorFault && QueryZebraErrorStatus(hw, out hqesErr, out hqesMedia, out hqesRibbon, out hqesHead);
                if (hqesValid && !hqesErr)
                {
                    result.HeadUp = false;
                    result.PaperOut = false;
                    result.RibbonOut = false;
                    result.OverTemp = false;
                    result.Paused = false;
                    return result;
                }
                if (!(hqesValid && hqesErr))
                {
                    Thread.Sleep(180);
                    ZebraHsStatus retry = QueryZebraHardwareStatus(hw, hasActiveSpoolJobs, out connectionLost);
                    if (connectionLost) return retry;
                    if (retry.Valid)
                    {
                        result = retry;
                    }
                    else if (hasActiveSpoolJobs || !firstSensorFault)
                    {
                        // Jangan paksakan trigger hanya karena USB sibuk/timeout
                        result.Paused = false;
                        result.HeadUp = false;
                        result.PaperOut = false;
                        result.RibbonOut = false;
                        result.OverTemp = false;
                        result.Valid = false;
                        return result;
                    }
                }
            }

            // Cross-check tambahan dengan ~HQES jika status sensor masih terindikasi error (bukan Pause murni)
            if (result.Valid && !result.Paused && (result.HeadUp || result.PaperOut || result.RibbonOut || result.OverTemp))
            {
                bool hqesErr = false, hqesMedia = false, hqesRibbon = false, hqesHead = false;
                if (QueryZebraErrorStatus(hw, out hqesErr, out hqesMedia, out hqesRibbon, out hqesHead) && !hqesErr)
                {
                    result.HeadUp = false;
                    result.PaperOut = false;
                    result.RibbonOut = false;
                    result.OverTemp = false;
                }
            }

            return result;
        }

        /**
         * Mengevaluasi kondisi Safety Printer secara menyeluruh:
         * 1. Koneksi fisik USB PnP / Symbolic Link / Spooler (mendeteksi Printer Mati / Kabel Dicabut secara instan).
         * 2. Status Windows Spooler & Job Queue.
         * 3. Status hardware langsung Zebra GK420t via ZPL ~HS (mendeteksi tombol Pause fisik, Cover terbuka, Paper Out, Ribbon Out)
         *    sekaligus mengosongkan RAM internal 4MB printer Zebra dengan perintah ~JA saat terjadi Safety Cancel.
         */
        private static SafetyEvaluation EvaluateAndEnforceSafety(string printerName, bool isActivePrintOrPreCheck, int expectedPages = 0)
        {
            SafetyEvaluation eval = new SafetyEvaluation
            {
                Triggered = false,
                SafetyCode = "",
                SafetyTitle = "",
                Reason = "",
                PortName = "",
                IsOnline = true,
                IsPaused = false,
                ActiveJobs = 0,
                ZebraHsOk = false,
                BufferFormats = 0,
                CancelledJobs = 0,
                CancelledJobNames = ""
            };

            IntPtr hPrinter;
            if (!OpenPrinterReadOnly(printerName, out hPrinter))
            {
                eval.IsOnline = false;
                if (isActivePrintOrPreCheck)
                {
                    eval.Triggered = true;
                    eval.SafetyCode = "PRINTER_OFFLINE";
                    eval.SafetyTitle = "PRINTER MATI / TIDAK TERDETEKSI";
                    eval.Reason = "Printer '" + printerName + "' tidak ditemukan atau mati (Power OFF / kabel terputus). Job print otomatis di-cancel.";
                    eval.CancelledJobs = 1;
                    eval.CancelledJobNames = "PCB Barcode Print";
                }
                return eval;
            }

            PRINTER_INFO_2 pi = new PRINTER_INFO_2();
            List<JOB_INFO_1> jobs;
            int foreignJobs = 0;

            try
            {
                uint needed = 0;
                GetPrinter(hPrinter, 2, IntPtr.Zero, 0, out needed);
                if (needed > 0)
                {
                    IntPtr pBuf = Marshal.AllocHGlobal((int)needed);
                    try
                    {
                        if (GetPrinter(hPrinter, 2, pBuf, needed, out needed))
                        {
                            pi = (PRINTER_INFO_2)Marshal.PtrToStructure(pBuf, typeof(PRINTER_INFO_2));
                        }
                    }
                    finally
                    {
                        Marshal.FreeHGlobal(pBuf);
                    }
                }

                eval.PortName = pi.pPortName ?? "";
                jobs = GetSpoolerJobs(hPrinter, out foreignJobs);
                eval.ActiveJobs = jobs.Count;
            }
            finally
            {
                ClosePrinter(hPrinter);
            }

            PrinterHardwareInfo hw = ResolvePrinterHardwareInfo(printerName, pi.pServerName, pi.pDriverName, eval.PortName, jobs.Count > 0);
            bool shouldEnforce = isActivePrintOrPreCheck || jobs.Count > 0;

            // --- CEK 1: PRINTER MATI / TIDAK TERDETEKSI (OFFLINE / POWER OFF / USB DISCONNECTED) ---
            bool spoolerOffline =
                (pi.Status & (PRINTER_STATUS_OFFLINE | PRINTER_STATUS_NOT_AVAILABLE | PRINTER_STATUS_SERVER_UNKNOWN)) != 0 ||
                (pi.Attributes & PRINTER_ATTRIBUTE_WORK_OFFLINE) != 0;

            bool jobOffline = false;
            foreach (JOB_INFO_1 j in jobs)
            {
                if ((j.Status & JOB_STATUS_OFFLINE) != 0)
                {
                    jobOffline = true;
                    break;
                }
            }

            if (spoolerOffline || jobOffline || !hw.IsOnline)
            {
                string offlineReason = "Printer '" + printerName + "' terdeteksi MATI (Power OFF) atau koneksi terputus pada port " + (string.IsNullOrEmpty(eval.PortName) ? "USB" : eval.PortName) + ". Seluruh perintah cetak telah dibatalkan otomatis dari antrean agar tidak mencetak ulang saat printer menyala kembali.";
                return ApplyOfflineEvaluation(eval, printerName, shouldEnforce, offlineReason);
            }

            // --- CEK 2: STATUS PAUSE / INTERVENSI DARI WINDOWS SPOOLER ATAU JOB QUEUE ---
            bool printerPausedFlag = (pi.Status & PRINTER_STATUS_PAUSED) != 0;
            bool printerStopFlag = (pi.Status & (
                PRINTER_STATUS_USER_INTERVENTION |
                PRINTER_STATUS_DOOR_OPEN |
                PRINTER_STATUS_PAPER_OUT |
                PRINTER_STATUS_PAPER_JAM |
                PRINTER_STATUS_PAPER_PROBLEM |
                PRINTER_STATUS_ERROR |
                PRINTER_STATUS_NO_TONER
            )) != 0;

            bool jobPausedOrStopped = false;
            string specificStopDetail = "Tombol Start / Pause pada printer tertekan (status Printer Paused / Terhenti)";

            if (printerPausedFlag)
            {
                specificStopDetail = "Tombol Start / Pause pada printer tertekan (Printer Paused)";
            }
            else if ((pi.Status & PRINTER_STATUS_DOOR_OPEN) != 0)
            {
                specificStopDetail = "Penutup (Cover/Head) printer terbuka atau tombol fisik printer tertekan";
            }
            else if ((pi.Status & PRINTER_STATUS_PAPER_OUT) != 0)
            {
                specificStopDetail = "Sensor label mendeteksi sticker habis / tertahan (Paper Out / Pause)";
            }
            else if ((pi.Status & PRINTER_STATUS_USER_INTERVENTION) != 0 || (pi.Status & PRINTER_STATUS_ERROR) != 0)
            {
                specificStopDetail = "Print terhenti di printer (Tombol Start/Pause tertekan / Butuh Intervensi Operator)";
            }

            foreach (JOB_INFO_1 j in jobs)
            {
                if ((j.Status & JOB_STATUS_PAUSED) != 0)
                {
                    jobPausedOrStopped = true;
                    specificStopDetail = "Job print terhenti karena tombol Start / Pause printer tertekan (JOB_PAUSED)";
                    break;
                }
                if ((j.Status & JOB_STATUS_BLOCKED_DEVQ) != 0)
                {
                    jobPausedOrStopped = true;
                    specificStopDetail = "Aliran cetak tertahan oleh tombol Start / Pause di printer (DEVICE_QUEUE_BLOCKED)";
                    break;
                }
                if ((j.Status & (JOB_STATUS_USER_INTERVENTION | JOB_STATUS_ERROR | JOB_STATUS_PAPEROUT)) != 0)
                {
                    jobPausedOrStopped = true;
                    specificStopDetail = "Proses cetak terhenti di printer (Error printer atau label habis)";
                    break;
                }
            }

            if (printerPausedFlag || printerStopFlag || jobPausedOrStopped)
            {
                eval.IsPaused = true;
                if (shouldEnforce)
                {
                    string jobNames;
                    int purged = PurgeOurJobsByName(printerName, out jobNames);
                    CancelZebraHardwareBuffer(printerName, hw);
                    ClearJobTrackerFile();
                    eval.Triggered = true;
                    eval.SafetyCode = "PRINTER_PAUSED_OR_STOPPED";
                    eval.SafetyTitle = "PRINT TERHENTI (TOMBOL START/PAUSE PRINTER) — JOB DI-CANCEL OTOMATIS";
                    eval.Reason = specificStopDetail + " pada printer '" + printerName + "'. Untuk mencegah duplikasi atau kerusakan urutan nomor seri barcode, job print telah di-cancel otomatis dari antrean cetak dan memori printer.";
                    eval.CancelledJobs = Math.Max(1, purged);
                    eval.CancelledJobNames = string.IsNullOrEmpty(jobNames) ? "PCB Barcode Print (Commanded Job)" : jobNames;
                    return eval;
                }
            }

            // Hitung durasi job tertahan di Spooler (jika masih ada job di Spooler)
            double jobStallElapsedSec = 0.0;
            bool spoolerStallTriggered = false;
            string activeTrackerKey = "";
            if (jobs.Count > 0)
            {
                JOB_INFO_1 topJob = jobs[0];
                if ((topJob.Status & JOB_STATUS_SPOOLING) == 0)
                {
                    activeTrackerKey = (printerName ?? "").Trim().ToLowerInvariant() + "|" + topJob.JobId + "|" + topJob.PagesPrinted;
                    spoolerStallTriggered = CheckIfJobStalledByHardwarePause(
                        printerName,
                        topJob.JobId,
                        topJob.PagesPrinted,
                        topJob.TotalPages,
                        expectedPages,
                        hw.IsZebra,
                        out jobStallElapsedSec
                    );
                }
            }
            else
            {
                ClearJobTrackerFile();
            }

            // --- CEK 3: DETEKSI HARDWARE REAL-TIME ZEBRA GK420t VIA ZPL ~HS (TOMBOL PAUSE FISIK, HEAD OPEN, PAPER/RIBBON OUT) ---
            // PENTING: JANGAN PERNAH mengirim byte ~HS / \x10HS ke endpoint USB selama Spooler masih aktif mengalirkan
            // data grafik label (jobs.Count > 0) kecuali job benar-benar macet melewati batas stallTimeoutSec,
            // agar paket query tidak menyisip ke tengah blok grafik ZPL (~DG / ^GF) dan menyebabkan label terlewat (skip).
            if (hw.IsZebra && (jobs.Count == 0 || spoolerStallTriggered))
            {
                bool connLost;
                ZebraHsStatus zst = QueryZebraHardwareStatus(hw, jobs.Count > 0, out connLost);
                if (connLost)
                {
                    string lostReason = "Printer '" + printerName + "' terputus atau dimatikan (Power OFF) saat proses cetak berlangsung pada port " + (string.IsNullOrEmpty(eval.PortName) ? "USB" : eval.PortName) + ". Seluruh perintah cetak telah di-cancel otomatis.";
                    return ApplyOfflineEvaluation(eval, printerName, shouldEnforce, lostReason);
                }

                if (zst.Valid)
                {
                    // Konfirmasi ganda untuk mencegah false positive dari kedipan sensor / paket transien saat streaming ZDesigner
                    if (zst.Paused || zst.HeadUp || zst.PaperOut || zst.RibbonOut || zst.OverTemp)
                    {
                        bool confirmConnLost;
                        zst = ConfirmZebraFaultStatus(hw, zst, jobs.Count > 0, out confirmConnLost);
                        if (confirmConnLost)
                        {
                            string lostReason = "Printer '" + printerName + "' terputus atau dimatikan (Power OFF) saat proses cetak berlangsung pada port " + (string.IsNullOrEmpty(eval.PortName) ? "USB" : eval.PortName) + ". Seluruh perintah cetak telah di-cancel otomatis.";
                            return ApplyOfflineEvaluation(eval, printerName, shouldEnforce, lostReason);
                        }
                    }

                    if (zst.Valid)
                    {
                        eval.ZebraHsOk = true;
                        eval.BufferFormats = zst.FormatsInBuffer + (zst.PartialFormat ? 1 : 0);

                        if (zst.Paused || zst.HeadUp || zst.PaperOut || zst.RibbonOut || zst.OverTemp)
                        {
                            string hwStopReason;
                            if (zst.HeadUp)
                            {
                                hwStopReason = "Penutup atas (Printhead / Cover) printer terbuka (status Hardware Head-Up)";
                            }
                            else if (zst.PaperOut)
                            {
                                hwStopReason = "Sensor label mendeteksi sticker habis / Out of Label (status Hardware Paper Out)";
                            }
                            else if (zst.RibbonOut)
                            {
                                hwStopReason = "Sensor pita karbon mendeteksi Ribbon habis / putus (status Hardware Ribbon Out)";
                            }
                            else if (zst.OverTemp)
                            {
                                hwStopReason = "Terdeteksi error anomali suhu Printhead terlalu panas (status Hardware Over-Temperature)";
                            }
                            else
                            {
                                hwStopReason = "Tombol fisik Start / Pause / Feed pada printer ditekan (status Hardware Pause aktif / lampu indikator berkedip)";
                            }

                            ApplyPausedOrStoppedEvaluation(eval, printerName, hw, hwStopReason, shouldEnforce);
                            if (eval.Triggered) return eval;
                        }
                        else
                        {
                            // Hardware Zebra secara eksplisit menjawab ~HS bahwa printer aktif normal (tidak Pause / tidak Error).
                            // Jangan pernah membatalkan job secara salah hanya karena Spooler masih mengalirkan halaman!
                            spoolerStallTriggered = false;
                            if (!string.IsNullOrEmpty(activeTrackerKey))
                            {
                                RefreshJobTrackerTimestamp(activeTrackerKey);
                            }
                        }
                    }
                }
                else
                {
                    // Bila ~HS timeout (printer Zebra sering menghentikan respons ~HS saat error keras), periksa ~HQES
                    bool hqesErr = false, hqesMedia = false, hqesRibbon = false, hqesHead = false;
                    if (QueryZebraErrorStatus(hw, out hqesErr, out hqesMedia, out hqesRibbon, out hqesHead))
                    {
                        if (hqesErr)
                        {
                            string errDetail = hqesHead
                                ? "Penutup atas (Printhead / Cover) printer terbuka (status ~HQES Head Open)"
                                : (hqesMedia
                                    ? "Sensor label mendeteksi sticker habis / Out of Label (status ~HQES Media Out)"
                                    : (hqesRibbon
                                        ? "Sensor pita karbon mendeteksi Ribbon habis / putus (status ~HQES Ribbon Out)"
                                        : "Terdeteksi error anomali hardware pada printer Zebra (status ~HQES ERROR aktif)"));

                            ApplyPausedOrStoppedEvaluation(eval, printerName, hw, errDetail, shouldEnforce);
                            if (eval.Triggered) return eval;
                        }
                        else
                        {
                            // Printer eksplisit menjawab ERRORS: 0 -> tidak ada error/anomaly, lanjutkan job!
                            spoolerStallTriggered = false;
                            if (!string.IsNullOrEmpty(activeTrackerKey))
                            {
                                RefreshJobTrackerTimestamp(activeTrackerKey);
                            }
                        }
                    }
                }
            }

            // --- CEK 4: FALLBACK DETEKSI JOB STALLED DI SPOOLER ---
            if (spoolerStallTriggered)
            {
                string jobNames;
                int purged = PurgeOurJobsByName(printerName, out jobNames);
                CancelZebraHardwareBuffer(printerName, hw);
                ClearJobTrackerFile();
                eval.IsPaused = true;
                eval.Triggered = true;
                eval.SafetyCode = "PRINTER_PAUSED_OR_STOPPED";
                eval.SafetyTitle = "PRINT TERHENTI (TOMBOL START/PAUSE PRINTER) — JOB DI-CANCEL OTOMATIS";
                eval.Reason = "Aliran data cetak tertahan di printer '" + printerName + "' karena tombol Start / Pause pada printer tertekan atau antrean perangkat terblokir. Job print otomatis di-cancel dari antrean dan memori printer untuk mencegah duplikasi barcode.";
                eval.CancelledJobs = Math.Max(1, purged);
                eval.CancelledJobNames = string.IsNullOrEmpty(jobNames) ? "PCB Barcode Print (Commanded Job)" : jobNames;
                return eval;
            }

            return eval;
        }

        private static string GetJobTrackerFilePath()
        {
            string baseDir = AppDomain.CurrentDomain.BaseDirectory;
            string dataDir = Path.Combine(baseDir, "data");
            if (!Directory.Exists(dataDir))
            {
                try { Directory.CreateDirectory(dataDir); } catch { }
            }
            return Path.Combine(dataDir, "spooler_job_tracker.txt");
        }

        private static void ClearJobTrackerFile()
        {
            try
            {
                string f = GetJobTrackerFilePath();
                if (File.Exists(f)) File.Delete(f);
            }
            catch { }
        }

        private static void RefreshJobTrackerTimestamp(string key)
        {
            if (string.IsNullOrEmpty(key)) return;
            try
            {
                string f = GetJobTrackerFilePath();
                File.WriteAllText(f, key + "^" + DateTime.UtcNow.Ticks.ToString());
            }
            catch { }
        }

        private static bool CheckIfJobStalledByHardwarePause(string printerName, uint jobId, uint pagesPrinted, uint totalPages, int expectedPages, bool isZebraUsb, out double elapsedSec)
        {
            elapsedSec = 0.0;
            try
            {
                string f = GetJobTrackerFilePath();
                long nowTicks = DateTime.UtcNow.Ticks;
                string key = (printerName ?? "").Trim().ToLowerInvariant() + "|" + jobId + "|" + pagesPrinted;

                // Banyak driver GDI (ZDesigner, Canon, Epson, dll.) tidak memperbarui PagesPrinted per lembar fisik
                // dan menahan job di Windows Spooler selama proses cetak batch berjalan. Gunakan batas waktu realistis
                // sesuai jumlah halaman agar pencetakan multi-halaman normal tidak pernah terhenti paksa.
                uint effectivePages = Math.Max(1u, Math.Max(totalPages, (uint)Math.Max(0, expectedPages)));
                double stallTimeoutSec;
                if (isZebraUsb)
                {
                    stallTimeoutSec = Math.Max(25.0, (effectivePages * 3.5) + 15.0);
                }
                else
                {
                    stallTimeoutSec = Math.Max(35.0, (effectivePages * 5.0) + 20.0);
                }

                if (File.Exists(f))
                {
                    string content = File.ReadAllText(f).Trim();
                    string[] parts = content.Split('^');
                    if (parts.Length == 2 && parts[0] == key)
                    {
                        long firstSeenTicks;
                        if (long.TryParse(parts[1], out firstSeenTicks))
                        {
                            elapsedSec = TimeSpan.FromTicks(nowTicks - firstSeenTicks).TotalSeconds;
                            if (elapsedSec >= stallTimeoutSec)
                            {
                                return true;
                            }
                            return false;
                        }
                    }
                }

                File.WriteAllText(f, key + "^" + nowTicks.ToString());
            }
            catch { }
            return false;
        }

        private static string BuildPrintersListJson()
        {
            string winDef = "";
            try
            {
                using (RegistryKey k = Registry.CurrentUser.OpenSubKey(@"Software\Microsoft\Windows NT\CurrentVersion\Windows"))
                {
                    if (k != null)
                    {
                        string dev = (k.GetValue("Device") as string) ?? "";
                        if (!string.IsNullOrEmpty(dev))
                        {
                            string[] p = dev.Split(',');
                            winDef = p[0].Trim();
                        }
                    }
                }
            }
            catch { }

            uint flags = PRINTER_ENUM_LOCAL | PRINTER_ENUM_CONNECTIONS;
            uint needed = 0, returned = 0;
            EnumPrinters(flags, null, 2, IntPtr.Zero, 0, out needed, out returned);

            StringBuilder sb = new StringBuilder();
            sb.Append("[");

            if (needed > 0)
            {
                IntPtr pBuf = Marshal.AllocHGlobal((int)needed);
                try
                {
                    if (EnumPrinters(flags, null, 2, pBuf, needed, out needed, out returned))
                    {
                        int sz = Marshal.SizeOf(typeof(PRINTER_INFO_2));
                        bool first = true;
                        for (int i = 0; i < returned; i++)
                        {
                            IntPtr pCur = new IntPtr(pBuf.ToInt64() + (i * sz));
                            PRINTER_INFO_2 pi = (PRINTER_INFO_2)Marshal.PtrToStructure(pCur, typeof(PRINTER_INFO_2));
                            string pName = pi.pPrinterName ?? "";
                            if (string.IsNullOrWhiteSpace(pName)) continue;

                            string pPort = pi.pPortName ?? "";
                            string pDriver = pi.pDriverName ?? "";
                            PrinterHardwareInfo hw = ResolvePrinterHardwareInfo(pName, pi.pServerName, pDriver, pPort);

                            bool spoolOffline =
                                (pi.Status & (PRINTER_STATUS_OFFLINE | PRINTER_STATUS_NOT_AVAILABLE | PRINTER_STATUS_SERVER_UNKNOWN)) != 0 ||
                                (pi.Attributes & PRINTER_ATTRIBUTE_WORK_OFFLINE) != 0;
                            bool spoolPaused = (pi.Status & PRINTER_STATUS_PAUSED) != 0;
                            bool spoolError = (pi.Status & (PRINTER_STATUS_ERROR | PRINTER_STATUS_PAPER_OUT | PRINTER_STATUS_PAPER_JAM | PRINTER_STATUS_DOOR_OPEN | PRINTER_STATUS_USER_INTERVENTION | PRINTER_STATUS_NO_TONER)) != 0;
                            bool tonerLow = (pi.Status & PRINTER_STATUS_TONER_LOW) != 0;

                            bool isReady = true;
                            string label = "Ready";
                            string rawSt = "Normal";

                            if (spoolOffline || !hw.IsOnline)
                            {
                                isReady = false;
                                label = "Offline";
                                rawSt = "Offline";
                            }
                            else if (spoolPaused)
                            {
                                isReady = false;
                                label = "Paused";
                                rawSt = "Paused";
                            }
                            else if (spoolError)
                            {
                                isReady = false;
                                label = "Error";
                                rawSt = "Error";
                            }
                            else if (tonerLow)
                            {
                                isReady = true;
                                label = "Toner Low";
                                rawSt = "TonerLow";
                            }

                            bool isDef = !string.IsNullOrEmpty(winDef) && string.Equals(pName, winDef, StringComparison.OrdinalIgnoreCase);

                            if (!first) sb.Append(",");
                            first = false;
                            sb.AppendFormat(
                                "{{\"name\":\"{0}\",\"status\":\"{1}\",\"raw_status\":\"{2}\",\"is_default\":{3},\"is_ready\":{4},\"port\":\"{5}\",\"driver\":\"{6}\"}}",
                                EscapeJson(pName),
                                EscapeJson(label),
                                EscapeJson(rawSt),
                                isDef ? "true" : "false",
                                isReady ? "true" : "false",
                                EscapeJson(pPort),
                                EscapeJson(pDriver)
                            );
                        }
                    }
                }
                finally
                {
                    Marshal.FreeHGlobal(pBuf);
                }
            }

            sb.Append("]");
            return sb.ToString();
        }

        private static string FormatSafetyJson(string printerName, SafetyEvaluation eval)
        {
            return string.Format(
                "{{\"success\":false,\"safety_triggered\":true,\"safety_code\":\"{0}\",\"safety_title\":\"{1}\",\"reason\":\"{2}\",\"printer\":\"{3}\",\"port\":\"{4}\",\"cancelled_jobs\":{5},\"cancelled_documents\":\"{6}\",\"timestamp\":\"{7}\"}}",
                EscapeJson(eval.SafetyCode),
                EscapeJson(eval.SafetyTitle),
                EscapeJson(eval.Reason),
                EscapeJson(printerName),
                EscapeJson(eval.PortName),
                eval.CancelledJobs,
                EscapeJson(eval.CancelledJobNames),
                DateTime.Now.ToString("HH:mm:ss")
            );
        }

        private static T WaitAsync<T>(IAsyncOperation<T> op, int timeoutMs = 30000)
        {
            if (op.Status == AsyncStatus.Started)
            {
                object sync = new object();
                bool disposed = false;
                ManualResetEventSlim ev = new ManualResetEventSlim(false);
                try
                {
                    op.Completed = (info, status) =>
                    {
                        lock (sync)
                        {
                            if (!disposed) ev.Set();
                        }
                    };
                    if (op.Status == AsyncStatus.Started && !ev.Wait(timeoutMs))
                    {
                        try { op.Cancel(); } catch { }
                        throw new TimeoutException("WinRT operation timed out.");
                    }
                }
                finally
                {
                    lock (sync)
                    {
                        disposed = true;
                        ev.Dispose();
                    }
                }
            }
            if (op.Status != AsyncStatus.Completed)
            {
                throw new Exception("WinRT operation failed with status: " + op.Status);
            }
            return op.GetResults();
        }

        private static void WaitAction(IAsyncAction act, int timeoutMs = 30000)
        {
            if (act.Status == AsyncStatus.Started)
            {
                object sync = new object();
                bool disposed = false;
                ManualResetEventSlim ev = new ManualResetEventSlim(false);
                try
                {
                    act.Completed = (info, status) =>
                    {
                        lock (sync)
                        {
                            if (!disposed) ev.Set();
                        }
                    };
                    if (act.Status == AsyncStatus.Started && !ev.Wait(timeoutMs))
                    {
                        try { act.Cancel(); } catch { }
                        throw new TimeoutException("WinRT action timed out.");
                    }
                }
                finally
                {
                    lock (sync)
                    {
                        disposed = true;
                        ev.Dispose();
                    }
                }
            }
            if (act.Status != AsyncStatus.Completed)
            {
                throw new Exception("WinRT action failed with status: " + act.Status);
            }
            act.GetResults();
        }

        private static string FindBrowser()
        {
            string localAppData = Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData);
            string[] candidates = new string[]
            {
                @"C:\Program Files\Google\Chrome\Application\chrome.exe",
                @"C:\Program Files (x86)\Google\Chrome\Application\chrome.exe",
                Path.Combine(localAppData, @"Google\Chrome\Application\chrome.exe"),
                @"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe",
                @"C:\Program Files\Microsoft\Edge\Application\msedge.exe"
            };

            foreach (string p in candidates)
            {
                if (File.Exists(p)) return p;
            }
            return "";
        }

        private static string EscapeJson(string s)
        {
            if (s == null) return "";
            return s.Replace("\\", "\\\\").Replace("\"", "\\\"").Replace("\r", "\\r").Replace("\n", "\\n");
        }

        private static bool ConvertHtmlToPdf(string htmlPath, string pdfPath, out string errorMsg)
        {
            errorMsg = "";
            string browser = FindBrowser();
            if (string.IsNullOrEmpty(browser) || !File.Exists(browser))
            {
                errorMsg = "Browser Chrome/Edge tidak ditemukan untuk merender dokumen.";
                return false;
            }

            if (File.Exists(pdfPath))
            {
                try { File.Delete(pdfPath); } catch { }
            }

            string fileUri = new Uri(Path.GetFullPath(htmlPath)).AbsoluteUri;
            string tempProfile = Path.Combine(
                Path.GetTempPath(),
                "pcb_print_pdf_" + Process.GetCurrentProcess().Id + "_" + Guid.NewGuid().ToString("N").Substring(0, 8)
            );
            if (!Directory.Exists(tempProfile))
            {
                try { Directory.CreateDirectory(tempProfile); } catch { }
            }

            string args = string.Format(
                "--headless --disable-gpu --no-first-run --no-default-browser-check --disable-extensions --disable-background-networking --disable-sync --disable-translate --disable-default-apps --mute-audio --no-pings --disable-component-update --no-pdf-header-footer --user-data-dir=\"{0}\" --print-to-pdf=\"{1}\" \"{2}\"",
                tempProfile,
                Path.GetFullPath(pdfPath),
                fileUri
            );

            ProcessStartInfo psi = new ProcessStartInfo
            {
                FileName = browser,
                Arguments = args,
                CreateNoWindow = true,
                UseShellExecute = false,
                WindowStyle = ProcessWindowStyle.Hidden
            };

            try
            {
                using (Process proc = Process.Start(psi))
                {
                    if (proc != null)
                    {
                        if (!proc.WaitForExit(60000))
                        {
                            try { proc.Kill(); } catch { }
                            errorMsg = "Timeout saat merender dokumen cetak.";
                            return false;
                        }
                    }
                }
            }
            catch (Exception ex)
            {
                errorMsg = "Gagal menjalankan renderer: " + ex.Message;
                return false;
            }
            finally
            {
                try
                {
                    if (Directory.Exists(tempProfile))
                    {
                        Directory.Delete(tempProfile, true);
                    }
                }
                catch { }
            }

            if (!File.Exists(pdfPath) || new FileInfo(pdfPath).Length == 0)
            {
                errorMsg = "File PDF hasil render tidak terbentuk.";
                return false;
            }

            return true;
        }

        private static PdfDocument LoadPdfDocument(string pdfPath, out List<PageMeta> metas)
        {
            metas = new List<PageMeta>();
            StorageFile file = WaitAsync(StorageFile.GetFileFromPathAsync(Path.GetFullPath(pdfPath)));
            PdfDocument pdfDoc = WaitAsync(PdfDocument.LoadFromFileAsync(file));

            uint count = pdfDoc.PageCount;
            for (uint i = 0; i < count; i++)
            {
                using (PdfPage page = pdfDoc.GetPage(i))
                {
                    double wDip = page.Size.Width;
                    double hDip = page.Size.Height;
                    metas.Add(new PageMeta
                    {
                        WidthDip = wDip,
                        HeightDip = hDip,
                        Width100 = (int)Math.Max(10, Math.Round(wDip * 100.0 / 96.0)),
                        Height100 = (int)Math.Max(10, Math.Round(hDip * 100.0 / 96.0))
                    });
                }
            }
            return pdfDoc;
        }

        private static byte[] ConvertBitmapTo1bppDib(Bitmap src, int threshold, bool bottomUp, out int stride)
        {
            int w = src.Width;
            int h = src.Height;
            stride = ((w + 31) / 32) * 4;
            byte[] dib = new byte[stride * h];

            BitmapData srcData = src.LockBits(new Rectangle(0, 0, w, h), ImageLockMode.ReadOnly, PixelFormat.Format32bppArgb);
            try
            {
                int srcStride = Math.Abs(srcData.Stride);
                byte[] sBytes = new byte[srcStride * h];
                Marshal.Copy(srcData.Scan0, sBytes, 0, sBytes.Length);

                for (int y = 0; y < h; y++)
                {
                    int sRow = y * srcStride;
                    int dRow = (bottomUp ? (h - 1 - y) : y) * stride;
                    for (int x = 0; x < w; x++)
                    {
                        int idx = sRow + (x * 4);
                        byte b = sBytes[idx];
                        byte g = sBytes[idx + 1];
                        byte r = sBytes[idx + 2];
                        byte a = sBytes[idx + 3];
                        if (a < 255)
                        {
                            int inv = 255 - a;
                            r = (byte)((r * a + 255 * inv) / 255);
                            g = (byte)((g * a + 255 * inv) / 255);
                            b = (byte)((b * a + 255 * inv) / 255);
                        }
                        int lum = (r * 299 + g * 587 + b * 114) / 1000;
                        if (lum >= threshold)
                        {
                            dib[dRow + (x >> 3)] |= (byte)(0x80 >> (x & 7));
                        }
                    }
                }
            }
            finally
            {
                src.UnlockBits(srcData);
            }
            return dib;
        }

        /**
         * Konversi langsung stream BMP uncompressed dari WinRT PdfPage ke 1-bpp bottom-up DIB
         * tanpa overhead kompresi/dekompresi PNG maupun alokasi GDI+ Bitmap.
         */
        private static byte[] RenderPdfPageDirect1bpp(PdfPage page, int reqW, int reqH, int threshold, out int actualW, out int actualH, out int stride)
        {
            PdfPageRenderOptions opts = new PdfPageRenderOptions
            {
                DestinationWidth = (uint)Math.Max(1, reqW),
                DestinationHeight = (uint)Math.Max(1, reqH),
                BitmapEncoderId = BmpEncoderGuid
            };

            using (InMemoryRandomAccessStream stream = new InMemoryRandomAccessStream())
            {
                WaitAction(page.RenderToStreamAsync(stream, opts));
                uint size = (uint)stream.Size;
                byte[] raw = new byte[size];
                using (DataReader reader = new DataReader(stream.GetInputStreamAt(0)))
                {
                    WaitAsync(reader.LoadAsync(size));
                    reader.ReadBytes(raw);
                }

                if (raw.Length >= 54 && raw[0] == 0x42 && raw[1] == 0x4D)
                {
                    int dataOffset = BitConverter.ToInt32(raw, 10);
                    int bmpW = BitConverter.ToInt32(raw, 18);
                    int bmpH = BitConverter.ToInt32(raw, 22);
                    short bpp = BitConverter.ToInt16(raw, 28);
                    int compression = BitConverter.ToInt32(raw, 30);

                    if (bmpW > 0 && bmpH != 0 && (bpp == 32 || bpp == 24) && (compression == 0 || compression == 3))
                    {
                        int absH = Math.Abs(bmpH);
                        bool srcBottomUp = (bmpH > 0);
                        int bytesPerPx = bpp / 8;
                        int srcStride = ((bmpW * bytesPerPx + 3) / 4) * 4;

                        if (dataOffset >= 54 && (dataOffset + (long)srcStride * absH) <= raw.Length)
                        {
                            actualW = bmpW;
                            actualH = absH;
                            stride = ((bmpW + 31) / 32) * 4;
                            byte[] dib = new byte[stride * absH];

                            for (int y = 0; y < absH; y++)
                            {
                                int srcY = srcBottomUp ? y : (absH - 1 - y);
                                int sRow = dataOffset + (srcY * srcStride);
                                int dRow = y * stride;

                                for (int x = 0; x < bmpW; x++)
                                {
                                    int idx = sRow + (x * bytesPerPx);
                                    byte b = raw[idx];
                                    byte g = raw[idx + 1];
                                    byte r = raw[idx + 2];
                                    if (bytesPerPx == 4)
                                    {
                                        byte a = raw[idx + 3];
                                        if (a < 255)
                                        {
                                            int inv = 255 - a;
                                            r = (byte)((r * a + 255 * inv) / 255);
                                            g = (byte)((g * a + 255 * inv) / 255);
                                            b = (byte)((b * a + 255 * inv) / 255);
                                        }
                                    }
                                    int lum = (r * 299 + g * 587 + b * 114) / 1000;
                                    if (lum >= threshold)
                                    {
                                        dib[dRow + (x >> 3)] |= (byte)(0x80 >> (x & 7));
                                    }
                                }
                            }
                            return dib;
                        }
                    }
                }

                // Fallback jika format stream bukan standard uncompressed BMP
                using (MemoryStream ms = new MemoryStream(raw))
                using (Bitmap bmp = new Bitmap(ms))
                {
                    actualW = bmp.Width;
                    actualH = bmp.Height;
                    return ConvertBitmapTo1bppDib(bmp, threshold, true, out stride);
                }
            }
        }

        private static byte[] Build1bppBitmapInfo(int w, int h, int stride)
        {
            byte[] bmi = new byte[48];
            BitConverter.GetBytes(40).CopyTo(bmi, 0);          // biSize
            BitConverter.GetBytes(w).CopyTo(bmi, 4);           // biWidth
            BitConverter.GetBytes(h).CopyTo(bmi, 8);           // biHeight (>0 = standard bottom-up DIB)
            BitConverter.GetBytes((short)1).CopyTo(bmi, 12);   // biPlanes
            BitConverter.GetBytes((short)1).CopyTo(bmi, 14);   // biBitCount = 1bpp monochrome
            BitConverter.GetBytes(0).CopyTo(bmi, 16);          // biCompression = BI_RGB
            BitConverter.GetBytes(stride * h).CopyTo(bmi, 20); // biSizeImage
            BitConverter.GetBytes(2).CopyTo(bmi, 32);          // biClrUsed = 2
            BitConverter.GetBytes(2).CopyTo(bmi, 36);          // biClrImportant = 2
            // Palette[0] = Pure Black (0,0,0), Palette[1] = Pure White (255,255,255)
            bmi[40] = 0; bmi[41] = 0; bmi[42] = 0; bmi[43] = 0;
            bmi[44] = 255; bmi[45] = 255; bmi[46] = 255; bmi[47] = 0;
            return bmi;
        }

        private static Bitmap Create1bppBitmapFromBottomUpDib(byte[] bottomUpDib, int w, int h, int dibStride, float dpiX, float dpiY)
        {
            Bitmap dst = new Bitmap(w, h, PixelFormat.Format1bppIndexed);
            dst.SetResolution(dpiX, dpiY);
            ColorPalette pal = dst.Palette;
            pal.Entries[0] = Color.FromArgb(255, 0, 0, 0);
            pal.Entries[1] = Color.FromArgb(255, 255, 255, 255);
            dst.Palette = pal;

            BitmapData dstData = dst.LockBits(new Rectangle(0, 0, w, h), ImageLockMode.WriteOnly, PixelFormat.Format1bppIndexed);
            try
            {
                int dstStride = Math.Abs(dstData.Stride);
                int copyBytes = Math.Min(dibStride, dstStride);
                for (int y = 0; y < h; y++)
                {
                    int srcRowIdx = (h - 1 - y) * dibStride;
                    IntPtr dstRow = new IntPtr(dstData.Scan0.ToInt64() + (y * dstStride));
                    Marshal.Copy(bottomUpDib, srcRowIdx, dstRow, copyBytes);
                }
            }
            finally
            {
                dst.UnlockBits(dstData);
            }
            return dst;
        }

        private static short FindMatchingDriverPaperId(string printerName, string portName, short targetWidthTenthsMm, short targetHeightTenthsMm)
        {
            try
            {
                int count = DeviceCapabilitiesW(printerName, portName, DC_PAPERS, IntPtr.Zero, IntPtr.Zero);
                int sizeCount = DeviceCapabilitiesW(printerName, portName, DC_PAPERSIZE, IntPtr.Zero, IntPtr.Zero);
                if (count <= 0 || sizeCount != count) return 0;

                IntPtr pPapers = Marshal.AllocHGlobal(count * 2);
                IntPtr pSizes = Marshal.AllocHGlobal(count * 8);
                try
                {
                    if (DeviceCapabilitiesW(printerName, portName, DC_PAPERS, pPapers, IntPtr.Zero) > 0 &&
                        DeviceCapabilitiesW(printerName, portName, DC_PAPERSIZE, pSizes, IntPtr.Zero) > 0)
                    {
                        for (int i = 0; i < count; i++)
                        {
                            short paperId = Marshal.ReadInt16(pPapers, i * 2);
                            int pw = Marshal.ReadInt32(pSizes, i * 8);
                            int ph = Marshal.ReadInt32(pSizes, (i * 8) + 4);
                            if (Math.Abs(pw - targetWidthTenthsMm) <= 5 && Math.Abs(ph - targetHeightTenthsMm) <= 5)
                            {
                                return paperId;
                            }
                        }
                    }
                }
                finally
                {
                    Marshal.FreeHGlobal(pPapers);
                    Marshal.FreeHGlobal(pSizes);
                }
            }
            catch { }
            return 0;
        }

        /**
         * Membuat Printer HDC satu kali menggunakan DEVMODE asli driver (menjaga kecepatan cetak ^PR,
         * darkness ~SD, sensor label, dan ZPL compression di ZDesigner GK420t tetap utuh seperti versi Web)
         * TANPA memanggil ResetDC di sela-sela halaman.
         */
        private static IntPtr CreateConfiguredPrinterDC(string printerName, double pageWidthDip, double pageHeightDip, out IntPtr allocatedDevMode)
        {
            allocatedDevMode = IntPtr.Zero;
            short targetWidthTenthsMm = (short)Math.Max(25, Math.Round(pageWidthDip * 254.0 / 96.0));
            short targetHeightTenthsMm = (short)Math.Max(25, Math.Round(pageHeightDip * 254.0 / 96.0));

            IntPtr hPrinter;
            if (!OpenPrinterReadOnly(printerName, out hPrinter))
            {
                return IntPtr.Zero;
            }

            string portName = "";
            try
            {
                uint needed = 0;
                GetPrinter(hPrinter, 2, IntPtr.Zero, 0, out needed);
                if (needed > 0)
                {
                    IntPtr pBuf = Marshal.AllocHGlobal((int)needed);
                    try
                    {
                        if (GetPrinter(hPrinter, 2, pBuf, needed, out needed))
                        {
                            PRINTER_INFO_2 pi = (PRINTER_INFO_2)Marshal.PtrToStructure(pBuf, typeof(PRINTER_INFO_2));
                            portName = pi.pPortName ?? "";
                        }
                    }
                    finally
                    {
                        Marshal.FreeHGlobal(pBuf);
                    }
                }

                int dmBytes = DocumentPropertiesW(IntPtr.Zero, hPrinter, printerName, IntPtr.Zero, IntPtr.Zero, 0);
                if (dmBytes > 0)
                {
                    int allocBytes = dmBytes + 256;
                    IntPtr pDevMode = Marshal.AllocHGlobal(allocBytes);
                    for (int z = 0; z < allocBytes; z++) Marshal.WriteByte(pDevMode, z, 0);

                    if (DocumentPropertiesW(IntPtr.Zero, hPrinter, printerName, pDevMode, IntPtr.Zero, DM_OUT_BUFFER) >= 0)
                    {
                        allocatedDevMode = pDevMode;

                        // Pastikan driver tidak menggandakan salinan sendiri (jumlah copy diatur oleh loop aplikasi)
                        short curCopies = Marshal.ReadInt16(pDevMode, 86);
                        bool copiesModified = false;
                        if (curCopies > 1)
                        {
                            int fields = Marshal.ReadInt32(pDevMode, 72);
                            Marshal.WriteInt32(pDevMode, 72, fields | DM_COPIES);
                            Marshal.WriteInt16(pDevMode, 86, (short)1);
                            copiesModified = true;
                        }

                        // Cek apakah ukuran stok bawaan driver saat ini sudah cocok (±3.0 mm) dengan dokumen
                        IntPtr probeHdc = CreateDCW("WINSPOOL", printerName, null, pDevMode);
                        if (probeHdc != IntPtr.Zero)
                        {
                            int physW = GetDeviceCaps(probeHdc, PHYSICALWIDTH);
                            int physH = GetDeviceCaps(probeHdc, PHYSICALHEIGHT);
                            int dpiX = GetDeviceCaps(probeHdc, LOGPIXELSX);
                            int dpiY = GetDeviceCaps(probeHdc, LOGPIXELSY);

                            double curWTenths = (dpiX > 0) ? (physW * 254.0 / dpiX) : 0;
                            double curHTenths = (dpiY > 0) ? (physH * 254.0 / dpiY) : 0;

                            if (Math.Abs(curWTenths - targetWidthTenthsMm) <= 5.0 &&
                                Math.Abs(curHTenths - targetHeightTenthsMm) <= 5.0)
                            {
                                if (!copiesModified)
                                {
                                    // Stok bawaan driver sudah persis cocok! Gunakan HDC murni tanpa modifikasi ukuran kertas.
                                    return probeHdc;
                                }
                                DeleteDC(probeHdc);
                                DocumentPropertiesW(IntPtr.Zero, hPrinter, printerName, pDevMode, pDevMode, DM_IN_BUFFER | DM_OUT_BUFFER);
                                IntPtr exactHdc = CreateDCW("WINSPOOL", printerName, null, pDevMode);
                                if (exactHdc != IntPtr.Zero) return exactHdc;
                            }
                            else if (Math.Abs(curWTenths - targetHeightTenthsMm) <= 5.0 &&
                                     Math.Abs(curHTenths - targetWidthTenthsMm) <= 5.0)
                            {
                                // Ukuran stok cocok namun orientasi terbalik -> balik orientasi saja
                                DeleteDC(probeHdc);
                                short curOrient = Marshal.ReadInt16(pDevMode, 76);
                                short newOrient = (curOrient == DMORIENT_LANDSCAPE) ? DMORIENT_PORTRAIT : DMORIENT_LANDSCAPE;
                                int fields = Marshal.ReadInt32(pDevMode, 72);
                                Marshal.WriteInt32(pDevMode, 72, fields | DM_ORIENTATION | DM_COPIES);
                                Marshal.WriteInt16(pDevMode, 76, newOrient);
                                Marshal.WriteInt16(pDevMode, 86, (short)1);
                                DocumentPropertiesW(IntPtr.Zero, hPrinter, printerName, pDevMode, pDevMode, DM_IN_BUFFER | DM_OUT_BUFFER);
                                IntPtr flippedHdc = CreateDCW("WINSPOOL", printerName, null, pDevMode);
                                if (flippedHdc != IntPtr.Zero) return flippedHdc;
                            }
                            else
                            {
                                DeleteDC(probeHdc);
                            }
                        }

                        // Jika stok aktif driver berbeda ukuran (misal pindah dari PCB 80x34mm ke Nameplate 98x16mm),
                        // sesuaikan ukuran kertas satu kali di awal tanpa menghapus private dmDriverExtra (speed/darkness).
                        short matchedPaperId = FindMatchingDriverPaperId(printerName, portName, targetWidthTenthsMm, targetHeightTenthsMm);
                        short paperKind = (matchedPaperId > 0) ? matchedPaperId : DMPAPER_USER;

                        int dmFields = Marshal.ReadInt32(pDevMode, 72);
                        dmFields |= DM_ORIENTATION | DM_PAPERSIZE | DM_PAPERWIDTH | DM_PAPERLENGTH | DM_COPIES;
                        Marshal.WriteInt32(pDevMode, 72, dmFields);
                        Marshal.WriteInt16(pDevMode, 76, DMORIENT_PORTRAIT);
                        Marshal.WriteInt16(pDevMode, 78, paperKind);
                        Marshal.WriteInt16(pDevMode, 80, targetHeightTenthsMm);
                        Marshal.WriteInt16(pDevMode, 82, targetWidthTenthsMm);
                        Marshal.WriteInt16(pDevMode, 86, (short)1);

                        DocumentPropertiesW(IntPtr.Zero, hPrinter, printerName, pDevMode, pDevMode, DM_IN_BUFFER | DM_OUT_BUFFER);

                        IntPtr customHdc = CreateDCW("WINSPOOL", printerName, null, pDevMode);
                        if (customHdc != IntPtr.Zero)
                        {
                            if (paperKind != DMPAPER_USER)
                            {
                                int cPhysW = GetDeviceCaps(customHdc, PHYSICALWIDTH);
                                int cPhysH = GetDeviceCaps(customHdc, PHYSICALHEIGHT);
                                int cDpiX = GetDeviceCaps(customHdc, LOGPIXELSX);
                                int cDpiY = GetDeviceCaps(customHdc, LOGPIXELSY);
                                double cWT = (cDpiX > 0) ? (cPhysW * 254.0 / cDpiX) : 0;
                                double cHT = (cDpiY > 0) ? (cPhysH * 254.0 / cDpiY) : 0;
                                if (Math.Abs(cWT - targetWidthTenthsMm) > 10.0 || Math.Abs(cHT - targetHeightTenthsMm) > 10.0)
                                {
                                    DeleteDC(customHdc);
                                    Marshal.WriteInt16(pDevMode, 78, DMPAPER_USER);
                                    Marshal.WriteInt16(pDevMode, 80, targetHeightTenthsMm);
                                    Marshal.WriteInt16(pDevMode, 82, targetWidthTenthsMm);
                                    DocumentPropertiesW(IntPtr.Zero, hPrinter, printerName, pDevMode, pDevMode, DM_IN_BUFFER | DM_OUT_BUFFER);
                                    customHdc = CreateDCW("WINSPOOL", printerName, null, pDevMode);
                                }
                            }
                            if (customHdc != IntPtr.Zero)
                            {
                                return customHdc;
                            }
                        }
                    }
                    else
                    {
                        Marshal.FreeHGlobal(pDevMode);
                    }
                }
            }
            finally
            {
                ClosePrinter(hPrinter);
            }

            return CreateDCW("WINSPOOL", printerName, null, IntPtr.Zero);
        }

        #region Native ZPL Mode (Option A - RAW Spooler for Zebra, preserving full Safety)

        sealed class MiniJson
        {
            private readonly string _s;
            private int _pos;

            private MiniJson(string s)
            {
                _s = s ?? "";
                _pos = 0;
            }

            public static object Parse(string json)
            {
                if (string.IsNullOrWhiteSpace(json)) return null;
                return new MiniJson(json).ParseValue();
            }

            private void SkipWs()
            {
                while (_pos < _s.Length && char.IsWhiteSpace(_s[_pos])) _pos++;
            }

            private object ParseValue()
            {
                SkipWs();
                if (_pos >= _s.Length) return null;
                char c = _s[_pos];
                if (c == '{') return ParseObject();
                if (c == '[') return ParseArray();
                if (c == '"') return ParseString();
                if (c == 't' && _s.IndexOf("true", _pos, StringComparison.Ordinal) == _pos) { _pos += 4; return true; }
                if (c == 'f' && _s.IndexOf("false", _pos, StringComparison.Ordinal) == _pos) { _pos += 5; return false; }
                if (c == 'n' && _s.IndexOf("null", _pos, StringComparison.Ordinal) == _pos) { _pos += 4; return null; }
                return ParseNumber();
            }

            private Dictionary<string, object> ParseObject()
            {
                Dictionary<string, object> dict = new Dictionary<string, object>(StringComparer.Ordinal);
                _pos++; // '{'
                SkipWs();
                if (_pos < _s.Length && _s[_pos] == '}') { _pos++; return dict; }
                while (_pos < _s.Length)
                {
                    SkipWs();
                    if (_pos >= _s.Length || _s[_pos] != '"') break;
                    string key = ParseString();
                    SkipWs();
                    if (_pos < _s.Length && _s[_pos] == ':') _pos++;
                    object val = ParseValue();
                    dict[key] = val;
                    SkipWs();
                    if (_pos < _s.Length && _s[_pos] == ',') { _pos++; continue; }
                    if (_pos < _s.Length && _s[_pos] == '}') { _pos++; break; }
                    break;
                }
                return dict;
            }

            private List<object> ParseArray()
            {
                List<object> list = new List<object>();
                _pos++; // '['
                SkipWs();
                if (_pos < _s.Length && _s[_pos] == ']') { _pos++; return list; }
                while (_pos < _s.Length)
                {
                    list.Add(ParseValue());
                    SkipWs();
                    if (_pos < _s.Length && _s[_pos] == ',') { _pos++; continue; }
                    if (_pos < _s.Length && _s[_pos] == ']') { _pos++; break; }
                    break;
                }
                return list;
            }

            private string ParseString()
            {
                _pos++; // '"'
                StringBuilder sb = new StringBuilder();
                while (_pos < _s.Length)
                {
                    char c = _s[_pos++];
                    if (c == '"') return sb.ToString();
                    if (c == '\\' && _pos < _s.Length)
                    {
                        char esc = _s[_pos++];
                        if (esc == '"' || esc == '\\' || esc == '/') sb.Append(esc);
                        else if (esc == 'b') sb.Append('\b');
                        else if (esc == 'f') sb.Append('\f');
                        else if (esc == 'n') sb.Append('\n');
                        else if (esc == 'r') sb.Append('\r');
                        else if (esc == 't') sb.Append('\t');
                        else if (esc == 'u' && (_pos + 4) <= _s.Length)
                        {
                            int code;
                            if (int.TryParse(_s.Substring(_pos, 4), System.Globalization.NumberStyles.HexNumber, System.Globalization.CultureInfo.InvariantCulture, out code))
                            {
                                sb.Append((char)code);
                            }
                            _pos += 4;
                        }
                        else sb.Append(esc);
                    }
                    else
                    {
                        sb.Append(c);
                    }
                }
                return sb.ToString();
            }

            private object ParseNumber()
            {
                int start = _pos;
                while (_pos < _s.Length)
                {
                    char c = _s[_pos];
                    if ((c >= '0' && c <= '9') || c == '-' || c == '+' || c == '.' || c == 'e' || c == 'E') _pos++;
                    else break;
                }
                double val;
                if (double.TryParse(_s.Substring(start, _pos - start), System.Globalization.NumberStyles.Float, System.Globalization.CultureInfo.InvariantCulture, out val))
                    return val;
                return 0.0;
            }
        }

        sealed class ZplPcbCell
        {
            public bool Empty;
            public bool NoBarcode;
            public bool IsEv;
            public string Barcode;
            public string Code;
            public string Batch;
            public string Custom;
        }

        sealed class ZplNameplateCell
        {
            public bool Empty;
            public bool NoBarcode;
            public bool NoQr;
            public string Barcode;
            public string Serial;
            public string Prod;
            public string ProdAlign;
            public string Qr;
            public string QrLabel;
        }

        sealed class ZplTemplatePayload
        {
            public string Template;
            public bool Rotate180;
            public double WidthMm;
            public double HeightMm;
            public List<List<ZplPcbCell>> PcbPages;
            public List<List<ZplNameplateCell>> NameplatePages;

            public int PageCount
            {
                get
                {
                    if (PcbPages != null) return PcbPages.Count;
                    if (NameplatePages != null) return NameplatePages.Count;
                    return 0;
                }
            }
        }

        private static string DictStr(Dictionary<string, object> d, string key, string defVal = "")
        {
            object v;
            if (d != null && d.TryGetValue(key, out v) && v != null) return v.ToString();
            return defVal;
        }

        private static bool DictBool(Dictionary<string, object> d, string key, bool defVal = false)
        {
            object v;
            if (d != null && d.TryGetValue(key, out v) && v is bool) return (bool)v;
            return defVal;
        }

        private static double DictDouble(Dictionary<string, object> d, string key, double defVal = 0.0)
        {
            object v;
            if (d != null && d.TryGetValue(key, out v) && v is double) return (double)v;
            return defVal;
        }

        private static ZplTemplatePayload TryExtractZplPayload(string htmlPath)
        {
            try
            {
                if (!File.Exists(htmlPath)) return null;
                string html = File.ReadAllText(htmlPath, Encoding.UTF8);
                string marker = "id=\"appZplPayload\"";
                int mIdx = html.IndexOf(marker, StringComparison.OrdinalIgnoreCase);
                if (mIdx < 0) return null;

                int gtIdx = html.IndexOf('>', mIdx);
                if (gtIdx < 0) return null;

                int endTagIdx = html.IndexOf("</script>", gtIdx + 1, StringComparison.OrdinalIgnoreCase);
                if (endTagIdx < 0) return null;

                string rawJson = html.Substring(gtIdx + 1, endTagIdx - (gtIdx + 1)).Trim().Replace("<\\/", "</");
                Dictionary<string, object> root = MiniJson.Parse(rawJson) as Dictionary<string, object>;
                if (root == null) return null;

                string tpl = DictStr(root, "template");
                object pagesObj;
                if (!root.TryGetValue("pages", out pagesObj)) return null;
                List<object> rawPages = pagesObj as List<object>;
                if (rawPages == null || rawPages.Count == 0) return null;

                if (string.Equals(tpl, "pcb_3x3", StringComparison.Ordinal))
                {
                    List<List<ZplPcbCell>> pages = new List<List<ZplPcbCell>>(rawPages.Count);
                    for (int p = 0; p < rawPages.Count; p++)
                    {
                        List<object> rawCells = rawPages[p] as List<object>;
                        if (rawCells == null) return null;
                        List<ZplPcbCell> cells = new List<ZplPcbCell>(9);
                        for (int c = 0; c < rawCells.Count && c < 9; c++)
                        {
                            Dictionary<string, object> cellObj = rawCells[c] as Dictionary<string, object>;
                            if (cellObj == null || DictBool(cellObj, "empty"))
                            {
                                cells.Add(new ZplPcbCell { Empty = true });
                                continue;
                            }
                            cells.Add(new ZplPcbCell
                            {
                                Empty = false,
                                NoBarcode = DictBool(cellObj, "noBarcode"),
                                IsEv = DictBool(cellObj, "isEv"),
                                Barcode = DictStr(cellObj, "barcode"),
                                Code = DictStr(cellObj, "code"),
                                Batch = DictStr(cellObj, "batch"),
                                Custom = DictStr(cellObj, "custom")
                            });
                        }
                        pages.Add(cells);
                    }

                    double wMm = DictDouble(root, "widthMm", 79.95);
                    double hMm = DictDouble(root, "heightMm", 34.03);
                    if (wMm <= 0) wMm = 79.95;
                    if (hMm <= 0) hMm = 34.03;

                    return new ZplTemplatePayload
                    {
                        Template = tpl,
                        Rotate180 = DictBool(root, "rotate180"),
                        WidthMm = wMm,
                        HeightMm = hMm,
                        PcbPages = pages
                    };
                }

                if (string.Equals(tpl, "nameplate_1x2", StringComparison.Ordinal))
                {
                    List<List<ZplNameplateCell>> npPages = new List<List<ZplNameplateCell>>(rawPages.Count);
                    for (int p = 0; p < rawPages.Count; p++)
                    {
                        List<object> rawCells = rawPages[p] as List<object>;
                        if (rawCells == null) return null;
                        List<ZplNameplateCell> cells = new List<ZplNameplateCell>(2);
                        for (int c = 0; c < rawCells.Count && c < 2; c++)
                        {
                            Dictionary<string, object> cellObj = rawCells[c] as Dictionary<string, object>;
                            if (cellObj == null || DictBool(cellObj, "empty"))
                            {
                                cells.Add(new ZplNameplateCell { Empty = true });
                                continue;
                            }
                            string prodAlign = DictStr(cellObj, "prodAlign", "L");
                            if (!string.Equals(prodAlign, "C", StringComparison.Ordinal)) prodAlign = "L";
                            cells.Add(new ZplNameplateCell
                            {
                                Empty = false,
                                NoBarcode = DictBool(cellObj, "noBarcode"),
                                NoQr = DictBool(cellObj, "noQr"),
                                Barcode = DictStr(cellObj, "barcode"),
                                Serial = DictStr(cellObj, "serial"),
                                Prod = DictStr(cellObj, "prod"),
                                ProdAlign = prodAlign,
                                Qr = DictStr(cellObj, "qr"),
                                QrLabel = DictStr(cellObj, "qrLabel")
                            });
                        }
                        npPages.Add(cells);
                    }

                    double wMm = DictDouble(root, "widthMm", 97.97);
                    double hMm = DictDouble(root, "heightMm", 16.02);
                    if (wMm <= 0) wMm = 97.97;
                    if (hMm <= 0) hMm = 16.02;

                    return new ZplTemplatePayload
                    {
                        Template = tpl,
                        Rotate180 = DictBool(root, "rotate180"),
                        WidthMm = wMm,
                        HeightMm = hMm,
                        NameplatePages = npPages
                    };
                }

                return null;
            }
            catch
            {
                return null;
            }
        }

        private static bool IsZebraTargetPrinter(string printerName)
        {
            IntPtr hPrn;
            if (!OpenPrinterReadOnly(printerName, out hPrn)) return false;
            try
            {
                uint needed = 0;
                GetPrinter(hPrn, 2, IntPtr.Zero, 0, out needed);
                if (needed > 0)
                {
                    IntPtr pBuf = Marshal.AllocHGlobal((int)needed);
                    try
                    {
                        if (GetPrinter(hPrn, 2, pBuf, needed, out needed))
                        {
                            PRINTER_INFO_2 pi = (PRINTER_INFO_2)Marshal.PtrToStructure(pBuf, typeof(PRINTER_INFO_2));
                            PrinterHardwareInfo hw = ResolvePrinterHardwareInfo(printerName, pi.pServerName, pi.pDriverName, pi.pPortName ?? "");
                            return hw != null && hw.IsZebra;
                        }
                    }
                    finally
                    {
                        Marshal.FreeHGlobal(pBuf);
                    }
                }
            }
            finally
            {
                ClosePrinter(hPrn);
            }
            return IsZebraIdentifier(printerName, "", "");
        }

        private static double QueryZebraPrinterDpi(string printerName, double widthMm, double heightMm)
        {
            IntPtr tmpHdc = IntPtr.Zero;
            IntPtr tmpDm = IntPtr.Zero;
            try
            {
                double wDip = widthMm * 96.0 / 25.4;
                double hDip = heightMm * 96.0 / 25.4;
                tmpHdc = CreateConfiguredPrinterDC(printerName, wDip, hDip, out tmpDm);
                if (tmpHdc != IntPtr.Zero)
                {
                    int dx = GetDeviceCaps(tmpHdc, LOGPIXELSX);
                    int dy = GetDeviceCaps(tmpHdc, LOGPIXELSY);
                    int minDpi = Math.Min(dx, dy);
                    if (minDpi >= 150 && minDpi <= 1200)
                    {
                        return minDpi;
                    }
                }
            }
            catch { }
            finally
            {
                if (tmpHdc != IntPtr.Zero)
                {
                    try { DeleteDC(tmpHdc); } catch { }
                }
                if (tmpDm != IntPtr.Zero)
                {
                    try { Marshal.FreeHGlobal(tmpDm); } catch { }
                }
            }
            return 203.2;
        }

        private static int CountFollowingDigits(string s, int startIdx)
        {
            int count = 0;
            for (int i = startIdx; i < s.Length; i++)
            {
                if (s[i] >= '0' && s[i] <= '9') count++;
                else break;
            }
            return count;
        }

        private static int EstimateCode128Modules(string data)
        {
            if (string.IsNullOrEmpty(data)) return 35;
            int modules = 35; // Start (11) + Checksum (11) + Stop (13)
            bool inSubsetC = false;
            int i = 0;
            while (i < data.Length)
            {
                int digitsAhead = CountFollowingDigits(data, i);
                if (!inSubsetC)
                {
                    if ((i == 0 && digitsAhead >= 2 && (digitsAhead % 2 == 0 || digitsAhead >= 4)) ||
                        (i > 0 && digitsAhead >= 4))
                    {
                        if (i > 0) modules += 11; // Code C switch symbol
                        inSubsetC = true;
                        modules += 11;
                        i += 2;
                        continue;
                    }
                    modules += 11;
                    i++;
                }
                else
                {
                    if (digitsAhead >= 2)
                    {
                        modules += 11;
                        i += 2;
                    }
                    else
                    {
                        modules += 11; // Code B switch symbol
                        inSubsetC = false;
                        modules += 11;
                        i++;
                    }
                }
            }
            return modules;
        }

        private static string FormatZplFd(string value, bool isBarcode)
        {
            if (string.IsNullOrEmpty(value)) return "^FD^FS";
            string clean = value.Replace("\r", " ").Replace("\n", " ");
            bool needsFh = clean.IndexOf('\\') >= 0 || clean.IndexOf('^') >= 0 || clean.IndexOf('~') >= 0 ||
                           (isBarcode && clean.IndexOf('>') >= 0);
            if (!needsFh)
            {
                return "^FD" + clean + "^FS";
            }

            StringBuilder sb = new StringBuilder(clean.Length + 16);
            for (int i = 0; i < clean.Length; i++)
            {
                char ch = clean[i];
                if (ch == '\\') sb.Append("\\5C");
                else if (ch == '^') sb.Append("\\5E");
                else if (ch == '~') sb.Append("\\7E");
                else if (isBarcode && ch == '>') sb.Append("\\3E");
                else sb.Append(ch);
            }
            return "^FH\\^FD" + sb.ToString() + "^FS";
        }

        private static string FormatZplQrFd(string value)
        {
            string body = FormatZplFd(value ?? "", false);
            if (body.StartsWith("^FH\\^FD", StringComparison.Ordinal))
            {
                return "^FH\\^FDMA," + body.Substring(7);
            }
            if (body.StartsWith("^FD", StringComparison.Ordinal))
            {
                return "^FDMA," + body.Substring(3);
            }
            return "^FDMA,^FS";
        }

        private static string BuildPcb3x3Zpl(ZplTemplatePayload payload, int copies, double dpi)
        {
            double scale = dpi / 203.2;
            int pw = Math.Max(100, (int)Math.Round(payload.WidthMm * dpi / 25.4));
            int ll = Math.Max(60, (int)Math.Round(payload.HeightMm * dpi / 25.4));
            int colW = pw / 3;
            int rowH = ll / 3;
            int defaultByW = Math.Max(2, (int)Math.Round(2.0 * scale));
            int maxBcWidth = colW - Math.Max(20, (int)Math.Round(28.0 * scale));
            int bcH = Math.Max(20, (int)Math.Round(38.0 * scale));
            int rowTopPad = Math.Max(2, (int)Math.Round(6.0 * scale));
            int gapAfterBc = Math.Max(2, (int)Math.Round(4.0 * scale));
            int gapAfterCode = Math.Max(2, (int)Math.Round(19.0 * scale));
            string orientCmd = payload.Rotate180 ? "^POI" : "^PON";

            StringBuilder zpl = new StringBuilder(payload.PcbPages.Count * copies * 1500);
            for (int c = 0; c < copies; c++)
            {
                for (int p = 0; p < payload.PcbPages.Count; p++)
                {
                    List<ZplPcbCell> cells = payload.PcbPages[p];
                    zpl.Append("^XA\n^CI28\n^LH0,0\n^PW").Append(pw).Append("\n^LL").Append(ll).Append('\n').Append(orientCmd).Append('\n');

                    for (int idx = 0; idx < cells.Count && idx < 9; idx++)
                    {
                        ZplPcbCell cell = cells[idx];
                        if (cell == null || cell.Empty) continue;

                        int row = idx / 3;
                        int col = idx % 3;
                        int colX = col * colW;
                        int rowY = row * rowH;

                        if (!cell.NoBarcode && !string.IsNullOrEmpty(cell.Barcode))
                        {
                            int modules = EstimateCode128Modules(cell.Barcode);
                            int byW = defaultByW;
                            while (byW > 1 && (modules * byW) > maxBcWidth)
                            {
                                byW--;
                            }
                            int bcW = modules * byW;
                            int minSideQuiet = Math.Max(12, (int)Math.Round(14.0 * scale));
                            int bcX = colX + Math.Max(minSideQuiet, (colW - bcW) / 2);
                            int bcY = rowY + rowTopPad;

                            zpl.Append("^BY").Append(byW).Append(",2.0,").Append(bcH)
                               .Append("^FO").Append(bcX).Append(',').Append(bcY)
                               .Append("^BCN,").Append(bcH).Append(",N,N,N,A")
                               .Append(FormatZplFd(cell.Barcode, true)).Append('\n');

                            int codeY = bcY + bcH + gapAfterBc;
                            int custY = codeY + gapAfterCode;

                            if (cell.IsEv)
                            {
                                int padX = Math.Max(4, (int)Math.Round(10.0 * scale));
                                int evCodeH = Math.Max(10, (int)Math.Round(15.0 * scale));
                                int evCodeW = Math.Max(9, (int)Math.Round(14.0 * scale));
                                int evBatchH = Math.Max(9, (int)Math.Round(13.0 * scale));
                                int evBatchW = Math.Max(8, (int)Math.Round(11.0 * scale));
                                int leftW = Math.Max(40, colW - (int)Math.Round(70.0 * scale));
                                int rightW = Math.Max(30, (int)Math.Round(55.0 * scale));
                                int rightX = colX + colW - rightW - padX;

                                if (!string.IsNullOrEmpty(cell.Code))
                                {
                                    zpl.Append("^FO").Append(colX + padX).Append(',').Append(codeY)
                                       .Append("^A0N,").Append(evCodeH).Append(',').Append(evCodeW)
                                       .Append("^FB").Append(leftW).Append(",1,0,L")
                                       .Append(FormatZplFd(cell.Code, false)).Append('\n');
                                }
                                if (!string.IsNullOrEmpty(cell.Batch))
                                {
                                    zpl.Append("^FO").Append(rightX).Append(',').Append(codeY + Math.Max(1, (int)Math.Round(1.0 * scale)))
                                       .Append("^A0N,").Append(evBatchH).Append(',').Append(evBatchW)
                                       .Append("^FB").Append(rightW).Append(",1,0,R")
                                       .Append(FormatZplFd(cell.Batch, false)).Append('\n');
                                }
                            }
                            else if (!string.IsNullOrEmpty(cell.Code))
                            {
                                int codeH = Math.Max(10, (int)Math.Round(17.0 * scale));
                                int codeW = Math.Max(9, (int)Math.Round(16.0 * scale));
                                zpl.Append("^FO").Append(colX).Append(',').Append(codeY)
                                   .Append("^A0N,").Append(codeH).Append(',').Append(codeW)
                                   .Append("^FB").Append(colW).Append(",1,0,C")
                                   .Append(FormatZplFd(cell.Code, false)).Append('\n');
                            }

                            if (!string.IsNullOrEmpty(cell.Custom))
                            {
                                int custH = Math.Max(9, (int)Math.Round(13.0 * scale));
                                double baseCustW = cell.Custom.Length > 34 ? 9.5 : (cell.Custom.Length > 28 ? 10.5 : 11.5);
                                int custW = Math.Max(8, (int)Math.Round(baseCustW * scale));
                                zpl.Append("^FO").Append(colX).Append(',').Append(custY)
                                   .Append("^A0N,").Append(custH).Append(',').Append(custW)
                                   .Append("^FB").Append(colW).Append(",1,0,C")
                                   .Append(FormatZplFd(cell.Custom, false)).Append('\n');
                            }
                        }
                        else
                        {
                            int c1Y = rowY + Math.Max(6, (int)Math.Round(22.0 * scale));
                            int c2Y = rowY + Math.Max(16, (int)Math.Round(48.0 * scale));
                            if (!string.IsNullOrEmpty(cell.Code))
                            {
                                zpl.Append("^FO").Append(colX).Append(',').Append(c1Y)
                                   .Append("^A0N,").Append(Math.Max(12, (int)Math.Round(20.0 * scale))).Append(',').Append(Math.Max(10, (int)Math.Round(18.0 * scale)))
                                   .Append("^FB").Append(colW).Append(",1,0,C")
                                   .Append(FormatZplFd(cell.Code, false)).Append('\n');
                            }
                            if (!string.IsNullOrEmpty(cell.Custom))
                            {
                                zpl.Append("^FO").Append(colX).Append(',').Append(c2Y)
                                   .Append("^A0N,").Append(Math.Max(10, (int)Math.Round(16.0 * scale))).Append(',').Append(Math.Max(9, (int)Math.Round(14.0 * scale)))
                                   .Append("^FB").Append(colW).Append(",1,0,C")
                                   .Append(FormatZplFd(cell.Custom, false)).Append('\n');
                            }
                        }
                    }

                    zpl.Append("^XZ\n");
                }
            }
            return zpl.ToString();
        }

        private static string BuildNameplate1x2Zpl(ZplTemplatePayload payload, int copies, double dpi)
        {
            double scale = dpi / 203.2;
            int pw = Math.Max(200, (int)Math.Round(payload.WidthMm * dpi / 25.4));
            int ll = Math.Max(40, (int)Math.Round(payload.HeightMm * dpi / 25.4));
            int stickerW = Math.Max(120, (int)Math.Round(45.05 * dpi / 25.4));
            int leftX = Math.Max(4, (int)Math.Round(12.0 * scale));
            int rightX = Math.Min(Math.Max(leftX + stickerW, pw - stickerW), (int)Math.Round(420.0 * scale));
            int rowY = Math.Max(0, (int)Math.Round(2.0 * scale));
            int defaultByW = Math.Max(2, (int)Math.Round(2.0 * scale));
            string orientCmd = payload.Rotate180 ? "^POI" : "^PON";

            StringBuilder zpl = new StringBuilder(payload.NameplatePages.Count * copies * 900);
            for (int c = 0; c < copies; c++)
            {
                for (int p = 0; p < payload.NameplatePages.Count; p++)
                {
                    List<ZplNameplateCell> cells = payload.NameplatePages[p];
                    zpl.Append("^XA\n^CI28\n^LH0,0\n^PW").Append(pw).Append("\n^LL").Append(ll).Append('\n').Append(orientCmd).Append('\n');

                    for (int idx = 0; idx < cells.Count && idx < 2; idx++)
                    {
                        ZplNameplateCell cell = cells[idx];
                        if (cell == null || cell.Empty) continue;

                        int colX = (idx == 0) ? leftX : rightX;
                        bool hasBarcode = !cell.NoBarcode && !string.IsNullOrEmpty(cell.Barcode);
                        bool hasQr = !cell.NoQr && !string.IsNullOrEmpty(cell.Qr);

                        int qrAreaW = hasQr ? Math.Max(60, (int)Math.Round(102.0 * scale)) : 0;
                        int qrAreaX = colX + stickerW - qrAreaW - Math.Max(2, (int)Math.Round(4.0 * scale));

                        int bcWrapX = colX + Math.Max(2, (int)Math.Round(4.0 * scale));
                        int bcWrapW = hasQr
                            ? Math.Max(100, qrAreaX - bcWrapX - Math.Max(4, (int)Math.Round(6.0 * scale)))
                            : Math.Max(120, stickerW - Math.Max(8, (int)Math.Round(12.0 * scale)));

                        if (hasBarcode)
                        {
                            int prodH = Math.Max(9, (int)Math.Round(14.0 * scale));
                            int prodW = Math.Max(8, (int)Math.Round(12.0 * scale));
                            int prodY = rowY + Math.Max(1, (int)Math.Round(2.0 * scale));
                            string prodAlign = string.Equals(cell.ProdAlign, "C", StringComparison.Ordinal) ? "C" : "L";

                            if (!string.IsNullOrEmpty(cell.Prod))
                            {
                                zpl.Append("^FO").Append(bcWrapX).Append(',').Append(prodY)
                                   .Append("^A0N,").Append(prodH).Append(',').Append(prodW)
                                   .Append("^FB").Append(bcWrapW).Append(",1,0,").Append(prodAlign)
                                   .Append(FormatZplFd(cell.Prod, false)).Append('\n');
                            }

                            int bcH = Math.Max(20, (int)Math.Round(42.0 * scale));
                            int bcY = prodY + prodH + Math.Max(2, (int)Math.Round(3.0 * scale));
                            int maxBcWidth = bcWrapW - Math.Max(12, (int)Math.Round(16.0 * scale));
                            int modules = EstimateCode128Modules(cell.Barcode);
                            int byW = defaultByW;
                            while (byW > 1 && (modules * byW) > maxBcWidth)
                            {
                                byW--;
                            }
                            int bcW = modules * byW;
                            int minQuiet = Math.Max(6, (int)Math.Round(8.0 * scale));
                            int bcX = bcWrapX + Math.Max(minQuiet, (bcWrapW - bcW) / 2);

                            zpl.Append("^BY").Append(byW).Append(",2.0,").Append(bcH)
                               .Append("^FO").Append(bcX).Append(',').Append(bcY)
                               .Append("^BCN,").Append(bcH).Append(",N,N,N,A")
                               .Append(FormatZplFd(cell.Barcode, true)).Append('\n');

                            if (!string.IsNullOrEmpty(cell.Serial))
                            {
                                int serialY = bcY + bcH + Math.Max(3, (int)Math.Round(5.0 * scale));
                                int serialH = Math.Max(14, (int)Math.Round(24.0 * scale));
                                int baseSerialW = Math.Max(12, (int)Math.Round(20.0 * scale));
                                int serialW = cell.Serial.Length > 15
                                    ? Math.Max(8, (int)Math.Round(baseSerialW * (15.0 / cell.Serial.Length)))
                                    : baseSerialW;

                                zpl.Append("^FO").Append(bcWrapX).Append(',').Append(serialY)
                                   .Append("^A0N,").Append(serialH).Append(',').Append(serialW)
                                   .Append("^FB").Append(bcWrapW).Append(",1,0,C")
                                   .Append(FormatZplFd(cell.Serial, false)).Append('\n');
                            }
                        }
                        else
                        {
                            int serialH = hasQr
                                ? Math.Max(16, (int)Math.Round(28.0 * scale))
                                : Math.Max(18, (int)Math.Round(32.0 * scale));
                            int baseSerialW = hasQr
                                ? Math.Max(12, (int)Math.Round(22.0 * scale))
                                : Math.Max(14, (int)Math.Round(26.0 * scale));
                            int serialW = (!string.IsNullOrEmpty(cell.Serial) && cell.Serial.Length > 15)
                                ? Math.Max(8, (int)Math.Round(baseSerialW * (15.0 / cell.Serial.Length)))
                                : baseSerialW;
                            int prodH = Math.Max(10, (int)Math.Round(16.0 * scale));
                            int prodW = Math.Max(9, (int)Math.Round(14.0 * scale));

                            if (hasQr)
                            {
                                int prodY = rowY + Math.Max(12, (int)Math.Round(24.0 * scale));
                                int serialY = prodY + prodH + Math.Max(4, (int)Math.Round(8.0 * scale));
                                if (!string.IsNullOrEmpty(cell.Prod))
                                {
                                    zpl.Append("^FO").Append(bcWrapX).Append(',').Append(prodY)
                                       .Append("^A0N,").Append(prodH).Append(',').Append(prodW)
                                       .Append("^FB").Append(bcWrapW).Append(",1,0,C")
                                       .Append(FormatZplFd(cell.Prod, false)).Append('\n');
                                }
                                if (!string.IsNullOrEmpty(cell.Serial))
                                {
                                    zpl.Append("^FO").Append(bcWrapX).Append(',').Append(serialY)
                                       .Append("^A0N,").Append(serialH).Append(',').Append(serialW)
                                       .Append("^FB").Append(bcWrapW).Append(",1,0,C")
                                       .Append(FormatZplFd(cell.Serial, false)).Append('\n');
                                }
                            }
                            else
                            {
                                int serialY = rowY + Math.Max(10, (int)Math.Round(22.0 * scale));
                                int prodY = serialY + serialH + Math.Max(4, (int)Math.Round(8.0 * scale));
                                if (!string.IsNullOrEmpty(cell.Serial))
                                {
                                    zpl.Append("^FO").Append(bcWrapX).Append(',').Append(serialY)
                                       .Append("^A0N,").Append(serialH).Append(',').Append(serialW)
                                       .Append("^FB").Append(bcWrapW).Append(",1,0,C")
                                       .Append(FormatZplFd(cell.Serial, false)).Append('\n');
                                }
                                if (!string.IsNullOrEmpty(cell.Prod))
                                {
                                    zpl.Append("^FO").Append(bcWrapX).Append(',').Append(prodY)
                                       .Append("^A0N,").Append(prodH).Append(',').Append(prodW)
                                       .Append("^FB").Append(bcWrapW).Append(",1,0,C")
                                       .Append(FormatZplFd(cell.Prod, false)).Append('\n');
                                }
                            }
                        }

                        if (hasQr)
                        {
                            int qrLblH = Math.Max(8, (int)Math.Round(13.0 * scale));
                            int qrLblW = Math.Max(7, (int)Math.Round(10.0 * scale));
                            int qrLblY = rowY + Math.Max(1, (int)Math.Round(2.0 * scale));
                            int qrLblPad = Math.Max(6, (int)Math.Round(10.0 * scale));

                            if (!string.IsNullOrEmpty(cell.QrLabel))
                            {
                                zpl.Append("^FO").Append(qrAreaX - qrLblPad).Append(',').Append(qrLblY)
                                   .Append("^A0N,").Append(qrLblH).Append(',').Append(qrLblW)
                                   .Append("^FB").Append(qrAreaW + qrLblPad).Append(",1,0,R")
                                   .Append(FormatZplFd(cell.QrLabel, false)).Append('\n');
                            }

                            int mag = Math.Max(2, Math.Min(6, (int)Math.Round(3.0 * scale)));
                            if (cell.Qr.Length > 60 && mag > 2) mag--;
                            int estQrModules = cell.Qr.Length > 35 ? 29 : 25;
                            int qrEstSize = estQrModules * mag;
                            int qrX = colX + stickerW - qrEstSize - Math.Max(4, (int)Math.Round(6.0 * scale));
                            int qrY = rowY + Math.Max(12, (int)Math.Round(16.0 * scale));

                            zpl.Append("^FO").Append(qrX).Append(',').Append(qrY)
                               .Append("^BQN,2,").Append(mag)
                               .Append(FormatZplQrFd(cell.Qr)).Append('\n');
                        }
                    }

                    zpl.Append("^XZ\n");
                }
            }
            return zpl.ToString();
        }

        private static string BuildZplFromPayload(ZplTemplatePayload payload, int copies, double dpi)
        {
            if (payload == null) return "";
            if (string.Equals(payload.Template, "nameplate_1x2", StringComparison.Ordinal))
            {
                return BuildNameplate1x2Zpl(payload, copies, dpi);
            }
            return BuildPcb3x3Zpl(payload, copies, dpi);
        }

        private static void SendRawZplDocument(string printerName, byte[] zplBytes)
        {
            IntPtr hPrn;
            if (!OpenPrinterReadOnly(printerName, out hPrn))
            {
                int err = Marshal.GetLastWin32Error();
                throw new Exception("Gagal membuka printer Zebra '" + printerName + "' (Win32 Error " + err + ").");
            }

            try
            {
                DOC_INFO_1W di = new DOC_INFO_1W
                {
                    pDocName = "PCB Barcode Print",
                    pOutputFile = null,
                    pDatatype = "RAW"
                };

                uint jobId = StartDocPrinterW(hPrn, 1, ref di);
                if (jobId == 0)
                {
                    int err = Marshal.GetLastWin32Error();
                    throw new Exception("Gagal memulai dokumen RAW ZPL di Windows Spooler (Win32 Error " + err + ").");
                }

                try
                {
                    if (!StartPagePrinter(hPrn))
                    {
                        int err = Marshal.GetLastWin32Error();
                        throw new Exception("Gagal memulai halaman RAW ZPL di Spooler (Win32 Error " + err + ").");
                    }

                    try
                    {
                        int offset = 0;
                        const int chunkSize = 32768;
                        while (offset < zplBytes.Length)
                        {
                            int len = Math.Min(chunkSize, zplBytes.Length - offset);
                            byte[] chunk = new byte[len];
                            System.Buffer.BlockCopy(zplBytes, offset, chunk, 0, len);
                            uint written = 0;
                            if (!WritePrinter(hPrn, chunk, (uint)len, out written) || written == 0)
                            {
                                int err = Marshal.GetLastWin32Error();
                                throw new Exception("Gagal menulis perintah ZPL ke Windows Spooler (Win32 Error " + err + ").");
                            }
                            offset += (int)written;
                        }
                    }
                    finally
                    {
                        EndPagePrinter(hPrn);
                    }
                }
                finally
                {
                    EndDocPrinter(hPrn);
                }
            }
            finally
            {
                ClosePrinter(hPrn);
            }
        }

        #endregion

        [MTAThread]
        static int Main(string[] args)
        {
            if (args.Length >= 1 && args[0] == "--list")
            {
                Console.WriteLine(BuildPrintersListJson());
                return 0;
            }

            if (args.Length >= 2 && args[0] == "--watch")
            {
                string watchPrinter = args[1];
                bool activeWatch = (args.Length >= 3 && args[2] == "1");
                int expectedPages = 0;
                if (args.Length >= 4)
                {
                    int.TryParse(args[3], out expectedPages);
                }
                SafetyEvaluation eval = EvaluateAndEnforceSafety(watchPrinter, activeWatch, expectedPages);
                if (eval.Triggered)
                {
                    Console.WriteLine(FormatSafetyJson(watchPrinter, eval));
                    return 0;
                }
                Console.WriteLine(string.Format(
                    "{{\"success\":true,\"safety_triggered\":false,\"printer\":\"{0}\",\"port\":\"{1}\",\"is_online\":{2},\"is_paused\":{3},\"active_jobs\":{4},\"zebra_hs_ok\":{5},\"buffer_formats\":{6}}}",
                    EscapeJson(watchPrinter),
                    EscapeJson(eval.PortName),
                    eval.IsOnline ? "true" : "false",
                    eval.IsPaused ? "true" : "false",
                    eval.ActiveJobs,
                    eval.ZebraHsOk ? "true" : "false",
                    eval.BufferFormats
                ));
                return 0;
            }

            if (args.Length >= 2 && args[0] == "--purge")
            {
                string purgePrinter = args[1];
                string names;
                int cancelled = PurgeOurJobsByName(purgePrinter, out names);

                IntPtr hPrn;
                if (OpenPrinterReadOnly(purgePrinter, out hPrn))
                {
                    PRINTER_INFO_2 pi = new PRINTER_INFO_2();
                    try
                    {
                        uint needed = 0;
                        GetPrinter(hPrn, 2, IntPtr.Zero, 0, out needed);
                        if (needed > 0)
                        {
                            IntPtr pBuf = Marshal.AllocHGlobal((int)needed);
                            try
                            {
                                if (GetPrinter(hPrn, 2, pBuf, needed, out needed))
                                {
                                    pi = (PRINTER_INFO_2)Marshal.PtrToStructure(pBuf, typeof(PRINTER_INFO_2));
                                }
                            }
                            finally
                            {
                                Marshal.FreeHGlobal(pBuf);
                            }
                        }
                    }
                    finally
                    {
                        ClosePrinter(hPrn);
                    }
                    PrinterHardwareInfo hw = ResolvePrinterHardwareInfo(purgePrinter, pi.pServerName, pi.pDriverName, pi.pPortName ?? "");
                    CancelZebraHardwareBuffer(purgePrinter, hw);
                }

                ClearJobTrackerFile();
                Console.WriteLine(string.Format(
                    "{{\"success\":true,\"purged_jobs\":{0},\"cancelled_documents\":\"{1}\",\"printer\":\"{2}\"}}",
                    cancelled,
                    EscapeJson(names),
                    EscapeJson(purgePrinter)
                ));
                return 0;
            }

            if (args.Length < 2)
            {
                Console.WriteLine("{\"success\":false,\"error\":\"Usage: DirectPrint.exe <htmlOrPdfPath> <printerName> [dpi] [--copies N] [--output-file path] [--dry-run]\"}");
                return 1;
            }

            string inputPath = args[0];
            string printerName = args[1];
            double fallbackDpi = 600.0;
            int copies = 1;
            string outputFile = null;
            bool dryRun = false;
            bool zplPreview = false;

            for (int i = 2; i < args.Length; i++)
            {
                if (args[i] == "--dry-run")
                {
                    dryRun = true;
                }
                else if (args[i] == "--zpl-preview")
                {
                    zplPreview = true;
                }
                else if (args[i] == "--copies" && (i + 1) < args.Length)
                {
                    int parsedCopies;
                    if (int.TryParse(args[++i], out parsedCopies) && parsedCopies >= 1 && parsedCopies <= 999)
                    {
                        copies = parsedCopies;
                    }
                }
                else if (args[i] == "--output-file" && (i + 1) < args.Length)
                {
                    outputFile = args[++i];
                }
                else
                {
                    double parsedDpi;
                    if (double.TryParse(args[i], out parsedDpi) && parsedDpi >= 150 && parsedDpi <= 1200)
                    {
                        fallbackDpi = parsedDpi;
                    }
                }
            }

            if (!File.Exists(inputPath))
            {
                Console.WriteLine("{\"success\":false,\"error\":\"File input cetak tidak ditemukan.\"}");
                return 1;
            }

            // PHASE 1: Pre-Print Safety Check (ringan & non-blocking sebelum render/spool)
            if (!dryRun && !zplPreview && string.IsNullOrEmpty(outputFile))
            {
                SafetyEvaluation preCheck = EvaluateAndEnforceSafety(printerName, true);
                if (preCheck.Triggered)
                {
                    Console.WriteLine(FormatSafetyJson(printerName, preCheck));
                    return 0;
                }
            }

            string pdfPath = inputPath;
            bool tempPdfCreated = false;
            IntPtr hdc = IntPtr.Zero;
            IntPtr pDevMode = IntPtr.Zero;

            try
            {
                // OPTION A (Native ZPL RAW Mode untuk printer Zebra pada layout PCB/EV 3x3 & Nameplate 1x2)
                if ((inputPath.EndsWith(".html", StringComparison.OrdinalIgnoreCase) ||
                     inputPath.EndsWith(".htm", StringComparison.OrdinalIgnoreCase)) &&
                    !dryRun && string.IsNullOrEmpty(outputFile))
                {
                    ZplTemplatePayload zplPayload = TryExtractZplPayload(inputPath);
                    if (zplPayload != null && zplPayload.PageCount > 0 && (zplPreview || IsZebraTargetPrinter(printerName)))
                    {
                        double zebraDpi = zplPreview
                            ? ((fallbackDpi >= 150 && fallbackDpi <= 400) ? fallbackDpi : 203.2)
                            : QueryZebraPrinterDpi(printerName, zplPayload.WidthMm, zplPayload.HeightMm);
                        string zplText = BuildZplFromPayload(zplPayload, copies, zebraDpi);

                        if (zplPreview)
                        {
                            Console.Write(zplText);
                            return 0;
                        }

                        // Re-check safety tepat sebelum membuka dokumen RAW di Windows Spooler
                        SafetyEvaluation zplMidCheck = EvaluateAndEnforceSafety(printerName, true);
                        if (zplMidCheck.Triggered)
                        {
                            Console.WriteLine(FormatSafetyJson(printerName, zplMidCheck));
                            return 0;
                        }

                        int totalZplPages = zplPayload.PageCount * copies;
                        SendRawZplDocument(printerName, Encoding.UTF8.GetBytes(zplText));

                        // Cek cepat pasca-EndDocPrinter (sama persis dengan jalur GDI agar safety watchdog tetap aktif)
                        ClearJobTrackerFile();
                        Thread.Sleep(450);
                        SafetyEvaluation zplPostCheck = EvaluateAndEnforceSafety(printerName, true, totalZplPages);
                        if (zplPostCheck.Triggered)
                        {
                            Console.WriteLine(FormatSafetyJson(printerName, zplPostCheck));
                            return 0;
                        }

                        Console.WriteLine(string.Format(
                            "{{\"success\":true,\"safety_triggered\":false,\"pages\":{0},\"printer\":\"{1}\",\"mode\":\"zpl\"}}",
                            totalZplPages,
                            EscapeJson(printerName)
                        ));
                        return 0;
                    }
                }

                if (inputPath.EndsWith(".html", StringComparison.OrdinalIgnoreCase) ||
                    inputPath.EndsWith(".htm", StringComparison.OrdinalIgnoreCase))
                {
                    pdfPath = Path.ChangeExtension(inputPath, ".pdf");
                    tempPdfCreated = true;
                    string err;
                    if (!ConvertHtmlToPdf(inputPath, pdfPath, out err))
                    {
                        Console.WriteLine("{\"success\":false,\"error\":\"" + EscapeJson(err) + "\"}");
                        return 1;
                    }
                }

                List<PageMeta> pages;
                PdfDocument pdfDoc = LoadPdfDocument(pdfPath, out pages);
                if (pages.Count == 0)
                {
                    Console.WriteLine("{\"success\":false,\"error\":\"Tidak ada halaman untuk dicetak.\"}");
                    return 1;
                }

                if (dryRun)
                {
                    Console.WriteLine(string.Format(
                        "{{\"success\":true,\"dry_run\":true,\"pages\":{0},\"width_100\":{1},\"height_100\":{2},\"printer\":\"{3}\"}}",
                        pages.Count * copies,
                        pages[0].Width100,
                        pages[0].Height100,
                        EscapeJson(printerName)
                    ));
                    return 0;
                }

                // PHASE 2: Siapkan Printer HDC satu kali untuk membaca resolusi asli hardware (misal 203 DPI pada Zebra GK420t)
                hdc = CreateConfiguredPrinterDC(printerName, pages[0].WidthDip, pages[0].HeightDip, out pDevMode);
                if (hdc == IntPtr.Zero)
                {
                    Console.WriteLine("{\"success\":false,\"error\":\"Printer tidak ditemukan atau tidak valid: " + EscapeJson(printerName) + "\"}");
                    return 1;
                }

                int dcX = GetDeviceCaps(hdc, LOGPIXELSX);
                int dcY = GetDeviceCaps(hdc, LOGPIXELSY);
                int offX = -GetDeviceCaps(hdc, PHYSICALOFFSETX);
                int offY = -GetDeviceCaps(hdc, PHYSICALOFFSETY);

                double devDpiX = (dcX >= 72 && dcX <= 4800) ? dcX : fallbackDpi;
                double devDpiY = (dcY >= 72 && dcY <= 4800) ? dcY : fallbackDpi;

                int scaleDown = 1;
                while ((devDpiX / scaleDown) > 1200.0 || (devDpiY / scaleDown) > 1200.0)
                {
                    scaleDown++;
                }

                double renderDpiX = devDpiX / scaleDown;
                double renderDpiY = devDpiY / scaleDown;
                double effectiveDpi = Math.Min(renderDpiX, renderDpiY);
                int threshold = (effectiveDpi <= 240.0) ? 165 : 155;

                // PHASE 3: Pre-render SELURUH halaman secara berurutan ke 1-bpp monochrome DIB di RAM SEBELUM StartDocW.
                // Eksekusi sekuensial menghindari race condition native WinRT PdfDocument/Direct2D saat jumlah halaman >= 20
                // sehingga tidak ada halaman yang gagal dirender atau terlewat.
                int uniqueCount = pages.Count;
                PreRendered1bppPage[] renderedPages = new PreRendered1bppPage[uniqueCount];

                for (int idx = 0; idx < uniqueCount; idx++)
                {
                    PageMeta pm = pages[idx];
                    int devW = Math.Max(1, (int)Math.Round(pm.WidthDip * devDpiX / 96.0));
                    int devH = Math.Max(1, (int)Math.Round(pm.HeightDip * devDpiY / 96.0));
                    int reqW = (scaleDown == 1) ? devW : Math.Max(1, (int)Math.Round(pm.WidthDip * renderDpiX / 96.0));
                    int reqH = (scaleDown == 1) ? devH : Math.Max(1, (int)Math.Round(pm.HeightDip * renderDpiY / 96.0));

                    using (PdfPage pdfPage = pdfDoc.GetPage((uint)idx))
                    {
                        int actualW, actualH, dibStride;
                        byte[] dibBits = RenderPdfPageDirect1bpp(pdfPage, reqW, reqH, threshold, out actualW, out actualH, out dibStride);
                        byte[] bmi = Build1bppBitmapInfo(actualW, actualH, dibStride);

                        renderedPages[idx] = new PreRendered1bppPage
                        {
                            DibBits = dibBits,
                            Bmi = bmi,
                            DibStride = dibStride,
                            SrcW = actualW,
                            SrcH = actualH,
                            DevW = devW,
                            DevH = devH,
                            WidthDip = pm.WidthDip,
                            HeightDip = pm.HeightDip
                        };
                    }
                }

                // Re-check cepat tepat sebelum membuka dokumen di Spooler
                if (string.IsNullOrEmpty(outputFile))
                {
                    SafetyEvaluation midCheck = EvaluateAndEnforceSafety(printerName, true);
                    if (midCheck.Triggered)
                    {
                        Console.WriteLine(FormatSafetyJson(printerName, midCheck));
                        return 0;
                    }
                }

                // Susun daftar urutan halaman penuh yang akan dicetak (mempertahankan urutan 100% akurat tanpa skip)
                List<PreRendered1bppPage> printSequence = new List<PreRendered1bppPage>(uniqueCount * copies);
                for (int c = 0; c < copies; c++)
                {
                    for (int i = 0; i < uniqueCount; i++)
                    {
                        printSequence.Add(renderedPages[i]);
                    }
                }

                // PHASE 4: Single-Job Continuous GDI Spooling (tanpa pemecahan batch per 6 halaman)
                // Seluruh halaman dikirim dalam satu dokumen StartDocW/EndDoc yang kontinu agar printer thermal
                // tidak berhenti/jeda/reset di tengah jalan setiap beberapa label.
                bool docEnded = false;
                try
                {
                    float hmX100 = (float)(-offX * 100.0 / devDpiX);
                    float hmY100 = (float)(-offY * 100.0 / devDpiY);

                    DOCINFOW docInfo = new DOCINFOW
                    {
                        cbSize = Marshal.SizeOf(typeof(DOCINFOW)),
                        lpszDocName = "PCB Barcode Print",
                        lpszOutput = string.IsNullOrEmpty(outputFile) ? null : outputFile,
                        lpszDatatype = null,
                        fwType = 0
                    };

                    int jobId = StartDocW(hdc, ref docInfo);
                    if (jobId <= 0)
                    {
                        int winErr = Marshal.GetLastWin32Error();
                        throw new Exception("Gagal memulai dokumen cetak di Windows Spooler (Win32 Error " + winErr + ").");
                    }

                    for (int globalPageIdx = 0; globalPageIdx < printSequence.Count; globalPageIdx++)
                    {
                        PreRendered1bppPage rp = printSequence[globalPageIdx];
                        if (StartPage(hdc) <= 0)
                        {
                            throw new Exception("Gagal memulai halaman cetak ke-" + (globalPageIdx + 1) + ".");
                        }

                        SetStretchBltMode(hdc, COLORONCOLOR);
                        int drawnLines = StretchDIBits(
                            hdc,
                            offX, offY, rp.DevW, rp.DevH,
                            0, 0, rp.SrcW, rp.SrcH,
                            rp.DibBits, rp.Bmi, DIB_RGB_COLORS, SRCCOPY
                        );

                        if (drawnLines <= 0)
                        {
                            using (Graphics g = Graphics.FromHdc(hdc))
                            using (Bitmap monoBmp = Create1bppBitmapFromBottomUpDib(rp.DibBits, rp.SrcW, rp.SrcH, rp.DibStride, (float)renderDpiX, (float)renderDpiY))
                            {
                                g.PageUnit = GraphicsUnit.Display;
                                g.InterpolationMode = InterpolationMode.NearestNeighbor;
                                g.PixelOffsetMode = PixelOffsetMode.Half;
                                g.SmoothingMode = SmoothingMode.None;
                                float targetW = (float)(rp.WidthDip * 100.0 / 96.0);
                                float targetH = (float)(rp.HeightDip * 100.0 / 96.0);
                                g.DrawImage(monoBmp, new RectangleF(-hmX100, -hmY100, targetW, targetH));
                            }
                        }

                        if (EndPage(hdc) <= 0)
                        {
                            throw new Exception("Gagal menutup halaman cetak ke-" + (globalPageIdx + 1) + ".");
                        }
                    }

                    EndDoc(hdc);
                    docEnded = true;
                }
                finally
                {
                    if (!docEnded && hdc != IntPtr.Zero)
                    {
                        try { AbortDoc(hdc); } catch { }
                    }
                }

                // Cek cepat pasca-EndDoc terakhir (tunggu drain USB 450ms agar ~HS tidak menabrak ekor paket ZPL terakhir)
                if (string.IsNullOrEmpty(outputFile))
                {
                    ClearJobTrackerFile();
                    Thread.Sleep(450);
                    SafetyEvaluation postCheck = EvaluateAndEnforceSafety(printerName, true, printSequence.Count);
                    if (postCheck.Triggered)
                    {
                        Console.WriteLine(FormatSafetyJson(printerName, postCheck));
                        return 0;
                    }
                }

                Console.WriteLine(string.Format(
                    "{{\"success\":true,\"safety_triggered\":false,\"pages\":{0},\"printer\":\"{1}\"}}",
                    printSequence.Count,
                    EscapeJson(printerName)
                ));
                return 0;
            }
            catch (Exception ex)
            {
                if (string.IsNullOrEmpty(outputFile))
                {
                    SafetyEvaluation errEval = EvaluateAndEnforceSafety(printerName, true);
                    if (errEval.Triggered)
                    {
                        Console.WriteLine(FormatSafetyJson(printerName, errEval));
                        return 0;
                    }
                }

                Console.WriteLine("{\"success\":false,\"error\":\"" + EscapeJson(ex.Message) + "\"}");
                return 1;
            }
            finally
            {
                if (hdc != IntPtr.Zero)
                {
                    try { DeleteDC(hdc); } catch { }
                }
                if (pDevMode != IntPtr.Zero)
                {
                    try { Marshal.FreeHGlobal(pDevMode); } catch { }
                }
                if (tempPdfCreated && File.Exists(pdfPath))
                {
                    try { File.Delete(pdfPath); } catch { }
                }
            }
        }
    }
}
