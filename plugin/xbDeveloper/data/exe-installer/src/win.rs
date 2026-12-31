// 桌面安装器 / 启动器公共 Win32 封装（纯 std，无外部依赖）
#![allow(non_snake_case, non_camel_case_types, dead_code, clippy::all)]

use std::ffi::c_void;
use std::fs::OpenOptions;
use std::io::Write as IoWrite;
use std::os::windows::ffi::OsStrExt;
use std::path::{Path, PathBuf};
use std::ptr::{null, null_mut};
use std::sync::atomic::{AtomicBool, Ordering};
use std::sync::Mutex;

pub type HWND = *mut c_void;
pub type HINSTANCE = *mut c_void;
pub type HICON = *mut c_void;
pub type HCURSOR = *mut c_void;
pub type HBRUSH = *mut c_void;
pub type HMENU = *mut c_void;
pub type HANDLE = *mut c_void;
pub type HDC = *mut c_void;
pub type HGLOBAL = *mut c_void;
pub type HFONT = *mut c_void;
pub type HRGN = *mut c_void;
pub type LRESULT = isize;
pub type WPARAM = usize;
pub type LPARAM = isize;
pub type HRESULT = i32;
pub type LPCWSTR = *const u16;
pub type LPWSTR = *mut u16;
pub type WNDPROC = extern "system" fn(HWND, u32, WPARAM, LPARAM) -> LRESULT;

pub const WM_CREATE: u32 = 0x0001;
pub const WM_DESTROY: u32 = 0x0002;
pub const WM_SIZE: u32 = 0x0005;
pub const WM_CLOSE: u32 = 0x0010;
pub const WM_SETICON: u32 = 0x0080;
pub const WM_TIMER: u32 = 0x0113;
pub const WM_COMMAND: u32 = 0x0111;
pub const WM_APP: u32 = 0x8000;
pub const WM_USER: u32 = 0x0400;
pub const WM_PAINT: u32 = 0x000F;
pub const WM_ERASEBKGND: u32 = 0x0014;
pub const WM_GETMINMAXINFO: u32 = 0x0024;
pub const WM_NCCALCSIZE: u32 = 0x0083;
pub const WM_MOUSEMOVE: u32 = 0x0200;
pub const WM_LBUTTONDOWN: u32 = 0x0201;
pub const WM_LBUTTONUP: u32 = 0x0202;
pub const WM_NCHITTEST: u32 = 0x0084;
pub const WM_NCACTIVATE: u32 = 0x0086;
pub const WM_NCMOUSEMOVE: u32 = 0x00A0;
pub const WM_NCRBUTTONUP: u32 = 0x00A5;
pub const WM_MOUSELEAVE: u32 = 0x02A3;
pub const WM_CAPTURECHANGED: u32 = 0x0215;
pub const WM_SYSCOMMAND: u32 = 0x0112;

pub const SW_MINIMIZE: i32 = 6;
pub const SW_MAXIMIZE: i32 = 3;
pub const SW_SHOWMAXIMIZED: i32 = 3;

pub const HTCAPTION: isize = 2;
pub const HTCLIENT_HIT: isize = 1;
pub const HTLEFT_HIT: isize = 10;
pub const HTRIGHT_HIT: isize = 11;
pub const HTTOP_HIT: isize = 12;
pub const HTTOPLEFT_HIT: isize = 13;
pub const HTTOPRIGHT_HIT: isize = 14;
pub const HTBOTTOM_HIT: isize = 15;
pub const HTBOTTOMLEFT_HIT: isize = 16;
pub const HTBOTTOMRIGHT_HIT: isize = 17;

pub const TITLEBAR_HEIGHT: i32 = 42;
pub const CHROME_MIN: u32 = 1;
pub const CHROME_MAX: u32 = 2;
pub const CHROME_CLOSE: u32 = 3;
pub const CHROME_SETTINGS: u32 = 4;
pub const CHROME_REFRESH: u32 = 5;


pub const SW_HIDE: i32 = 0;
pub const SW_SHOWNORMAL: i32 = 1;
pub const SW_SHOW: i32 = 5;
pub const SW_RESTORE: i32 = 9;

pub const WS_OVERLAPPEDWINDOW: u32 = 0x00CF0000;
pub const WS_POPUP: u32 = 0x80000000;
pub const WS_THICKFRAME: u32 = 0x00040000;
pub const WS_MAXIMIZEBOX: u32 = 0x00010000;
pub const WS_CAPTION: u32 = 0x00C00000;
pub const WS_SYSMENU: u32 = 0x00080000;
pub const WS_MINIMIZEBOX: u32 = 0x00020000;
pub const WS_VISIBLE: u32 = 0x10000000;
pub const WS_EX_APPWINDOW: u32 = 0x00040000;
pub const WS_EX_LAYERED: u32 = 0x00080000;
pub const LWA_ALPHA: u32 = 0x00000002;
pub const GWL_EXSTYLE: i32 = -20;
pub const SW_SHOWNOACTIVATE: i32 = 4;

pub const SWP_NOSIZE: u32 = 0x0001;
pub const SWP_NOMOVE: u32 = 0x0002;
pub const SWP_NOZORDER: u32 = 0x0004;
pub const SWP_NOACTIVATE: u32 = 0x0010;
pub const SWP_SHOWWINDOW: u32 = 0x0040;
pub const SWP_FRAMECHANGED: u32 = 0x0020;

pub const ICON_SMALL: usize = 0;
pub const ICON_BIG: usize = 1;
pub const IMAGE_ICON: u32 = 1;
pub const LR_DEFAULTCOLOR: u32 = 0;
pub const LR_SHARED: u32 = 0x00008000;

pub const NIM_ADD: u32 = 0x00000000;
pub const NIM_MODIFY: u32 = 0x00000001;
pub const NIM_DELETE: u32 = 0x00000002;
pub const NIF_MESSAGE: u32 = 0x00000001;
pub const NIF_ICON: u32 = 0x00000002;
pub const NIF_TIP: u32 = 0x00000004;
pub const NIF_INFO: u32 = 0x00000010;
pub const NIIF_INFO: u32 = 0x00000001;
pub const NIIF_WARNING: u32 = 0x00000002;

pub const TPM_RIGHTBUTTON: u32 = 0x0002;
pub const TPM_BOTTOMALIGN: u32 = 0x0020;
pub const TPM_LEFTALIGN: u32 = 0x0000;
pub const MF_STRING: u32 = 0x00000000;
pub const MF_SEPARATOR: u32 = 0x00000800;

pub const MB_OK: u32 = 0x00000000;
pub const MB_ICONERROR: u32 = 0x00000010;
pub const MB_ICONINFORMATION: u32 = 0x00000040;
pub const MB_SETFOREGROUND: u32 = 0x00010000;
pub const MB_TOPMOST: u32 = 0x00040000;

pub const BIF_RETURNONLYFSDIRS: u32 = 0x00000001;
pub const BIF_EDITBOX: u32 = 0x00000010;
pub const BIF_NEWDIALOGSTYLE: u32 = 0x00000040;

pub const CREATE_NO_WINDOW: u32 = 0x08000000;
pub const CREATE_NEW_PROCESS_GROUP: u32 = 0x00000200;
pub const STARTF_USESTDHANDLES: u32 = 0x00000100;
pub const STARTF_USESHOWWINDOW: u32 = 0x00000001;
pub const FILE_ATTRIBUTE_NORMAL: u32 = 0x00000080;
pub const GENERIC_WRITE: u32 = 0x40000000;
pub const GENERIC_READ: u32 = 0x80000000;
pub const FILE_SHARE_READ: u32 = 0x00000001;
pub const FILE_SHARE_WRITE: u32 = 0x00000002;
pub const CREATE_ALWAYS: u32 = 4;
pub const OPEN_EXISTING: u32 = 3;
pub const HANDLE_FLAG_INHERIT: u32 = 0x00000001;
pub const MOVEFILE_REPLACE_EXISTING: u32 = 0x00000001;
pub const MOVEFILE_WRITE_THROUGH: u32 = 0x00000008;
pub const INVALID_FILE_ATTRIBUTES: u32 = 0xFFFFFFFF;
pub const FILE_ATTRIBUTE_DIRECTORY: u32 = 0x00000010;

pub const SM_CXSCREEN: i32 = 0;
pub const SM_CYSCREEN: i32 = 1;

pub const IDC_ARROW: LPCWSTR = 32512 as LPCWSTR;
pub const IDI_APPLICATION: LPCWSTR = 32512 as LPCWSTR;

pub const WAIT_OBJECT_0: u32 = 0;
pub const INFINITE: u32 = 0xFFFFFFFF;

#[repr(C)]
#[derive(Clone, Copy, Default)]
pub struct POINT {
    pub x: i32,
    pub y: i32,
}

#[repr(C)]
#[derive(Clone, Copy, Default)]
pub struct RECT {
    pub left: i32,
    pub top: i32,
    pub right: i32,
    pub bottom: i32,
}

#[repr(C)]
pub struct WNDCLASSEXW {
    pub cbSize: u32,
    pub style: u32,
    pub lpfnWndProc: Option<WNDPROC>,
    pub cbClsExtra: i32,
    pub cbWndExtra: i32,
    pub hInstance: HINSTANCE,
    pub hIcon: HICON,
    pub hCursor: HCURSOR,
    pub hbrBackground: HBRUSH,
    pub lpszMenuName: LPCWSTR,
    pub lpszClassName: LPCWSTR,
    pub hIconSm: HICON,
}

#[repr(C)]
pub struct MSG {
    pub hwnd: HWND,
    pub message: u32,
    pub wParam: WPARAM,
    pub lParam: LPARAM,
    pub time: u32,
    pub pt: POINT,
    pub lPrivate: u32,
}

#[repr(C)]
pub struct NOTIFYICONDATAW {
    pub cbSize: u32,
    pub hWnd: HWND,
    pub uID: u32,
    pub uFlags: u32,
    pub uCallbackMessage: u32,
    pub hIcon: HICON,
    pub szTip: [u16; 128],
    pub dwState: u32,
    pub dwStateMask: u32,
    pub szInfo: [u16; 256],
    pub uVersion: u32,
    pub szInfoTitle: [u16; 64],
    pub dwInfoFlags: u32,
    pub guidItem: [u32; 4],
    pub hBalloonIcon: HICON,
}

#[repr(C)]
pub struct BROWSEINFOW {
    pub hwndOwner: HWND,
    pub pidlRoot: *mut c_void,
    pub pszDisplayName: LPWSTR,
    pub lpszTitle: LPCWSTR,
    pub ulFlags: u32,
    pub lpfn: Option<extern "system" fn(HWND, u32, LPARAM, LPARAM) -> i32>,
    pub lParam: LPARAM,
    pub iImage: i32,
}

#[repr(C)]
pub struct SECURITY_ATTRIBUTES {
    pub nLength: u32,
    pub lpSecurityDescriptor: *mut c_void,
    pub bInheritHandle: i32,
}

#[repr(C)]
pub struct STARTUPINFOW {
    pub cb: u32,
    pub lpReserved: LPWSTR,
    pub lpDesktop: LPWSTR,
    pub lpTitle: LPWSTR,
    pub dwX: u32,
    pub dwY: u32,
    pub dwXSize: u32,
    pub dwYSize: u32,
    pub dwXCountChars: u32,
    pub dwYCountChars: u32,
    pub dwFillAttribute: u32,
    pub dwFlags: u32,
    pub wShowWindow: u16,
    pub cbReserved2: u16,
    pub lpReserved2: *mut u8,
    pub hStdInput: HANDLE,
    pub hStdOutput: HANDLE,
    pub hStdError: HANDLE,
}

#[repr(C)]
pub struct PROCESS_INFORMATION {
    pub hProcess: HANDLE,
    pub hThread: HANDLE,
    pub dwProcessId: u32,
    pub dwThreadId: u32,
}

/// CryptoAPI 数据块，用于账号密码等敏感配置的 DPAPI 加解密
#[repr(C)]
struct DATA_BLOB {
    cbData: u32,
    pbData: *mut u8,
}

#[repr(C)]
pub struct PAINTSTRUCT {
    pub hdc: HDC,
    pub fErase: i32,
    pub rcPaint: RECT,
    pub fRestore: i32,
    pub fIncUpdate: i32,
    pub rgbReserved: [u8; 32],
}

#[repr(C)]
pub struct TRACKMOUSEEVENT {
    pub cbSize: u32,
    pub dwFlags: u32,
    pub hwndTrack: HWND,
    pub dwHoverTime: u32,
}

/// 窗口位置信息，用于动画结束后还原窗口的常规位置与最大化状态
#[repr(C)]
#[derive(Clone, Copy, Default)]
pub struct WINDOWPLACEMENT {
    pub length: u32,
    pub flags: u32,
    pub showCmd: u32,
    pub ptMinPosition: POINT,
    pub ptMaxPosition: POINT,
    pub rcNormalPosition: RECT,
}

#[repr(C)]
pub struct TRIVERTEX {
    pub x: i32,
    pub y: i32,
    pub Red: u16,
    pub Green: u16,
    pub Blue: u16,
    pub Alpha: u16,
}

#[repr(C)]
pub struct GRADIENT_RECT {
    pub UpperLeft: u32,
    pub LowerRight: u32,
}

#[repr(C)]
pub struct MINMAXINFO {
    pub ptReserved: POINT,
    pub ptMaxSize: POINT,
    pub ptMaxPosition: POINT,
    pub ptMinTrackSize: POINT,
    pub ptMaxTrackSize: POINT,
}

#[repr(C)]
pub struct MONITORINFO {
    pub cbSize: u32,
    pub rcMonitor: RECT,
    pub rcWork: RECT,
    pub dwFlags: u32,
}

/// 将最大化尺寸与位置限制在当前显示器工作区（避开任务栏）
pub unsafe fn apply_workarea_max_bounds(hwnd: HWND, mmi: *mut MINMAXINFO) {
    if mmi.is_null() {
        return;
    }
    let mon = MonitorFromWindow(hwnd, 2);
    if mon.is_null() {
        return;
    }
    let mut mi: MONITORINFO = std::mem::zeroed();
    mi.cbSize = std::mem::size_of::<MONITORINFO>() as u32;
    if GetMonitorInfoW(mon, &mut mi) != 0 {
        (*mmi).ptMaxPosition.x = (mi.rcWork.left - mi.rcMonitor.left).abs();
        (*mmi).ptMaxPosition.y = (mi.rcWork.top - mi.rcMonitor.top).abs();
        (*mmi).ptMaxSize.x = (mi.rcWork.right - mi.rcWork.left).abs();
        (*mmi).ptMaxSize.y = (mi.rcWork.bottom - mi.rcWork.top).abs();
    }
}

/// 最大化后校验窗口矩形：若超出显示器工作区（遮挡任务栏），重新贴合工作区
pub unsafe fn ensure_maximized_in_workarea(hwnd: HWND) {
    if IsZoomed(hwnd) == 0 {
        return;
    }
    let mon = MonitorFromWindow(hwnd, 2);
    if mon.is_null() {
        return;
    }
    let mut mi: MONITORINFO = std::mem::zeroed();
    mi.cbSize = std::mem::size_of::<MONITORINFO>() as u32;
    if GetMonitorInfoW(mon, &mut mi) == 0 {
        return;
    }
    let mut wr = RECT::default();
    if GetWindowRect(hwnd, &mut wr) == 0 {
        return;
    }
    let t = mi.rcWork;
    if wr.left == t.left && wr.top == t.top && wr.right == t.right && wr.bottom == t.bottom {
        return;
    }
    if wr.left < t.left || wr.top < t.top || wr.right > t.right || wr.bottom > t.bottom {
        let w = t.right - t.left;
        let h = t.bottom - t.top;
        SetWindowPos(
            hwnd,
            null_mut(),
            t.left,
            t.top,
            w,
            h,
            SWP_NOZORDER | SWP_NOACTIVATE,
        );
    }
}

#[link(name = "kernel32")]
extern "system" {
    pub fn GetModuleHandleW(name: LPCWSTR) -> HINSTANCE;
    pub fn GetModuleFileNameW(hModule: HINSTANCE, buf: LPWSTR, size: u32) -> u32;
    pub fn LoadLibraryW(name: LPCWSTR) -> HINSTANCE;
    pub fn GetProcAddress(h: HINSTANCE, name: *const u8) -> *const c_void;
    pub fn GetLastError() -> u32;
    pub fn CreateFileW(
        name: LPCWSTR,
        access: u32,
        share: u32,
        sa: *mut SECURITY_ATTRIBUTES,
        creation: u32,
        flags: u32,
        template: HANDLE,
    ) -> HANDLE;
    pub fn ReadFile(h: HANDLE, buf: *mut u8, len: u32, read: *mut u32, overlapped: *mut c_void) -> i32;
    pub fn WriteFile(h: HANDLE, buf: *const u8, len: u32, written: *mut u32, overlapped: *mut c_void) -> i32;
    pub fn CloseHandle(h: HANDLE) -> i32;
    pub fn CreatePipe(read: *mut HANDLE, write: *mut HANDLE, sa: *mut SECURITY_ATTRIBUTES, size: u32) -> i32;
    pub fn SetHandleInformation(h: HANDLE, mask: u32, flags: u32) -> i32;
    pub fn CreateProcessW(
        app: LPCWSTR,
        cmdline: LPWSTR,
        proc_attrs: *mut c_void,
        thread_attrs: *mut c_void,
        inherit: i32,
        flags: u32,
        env: *mut c_void,
        cwd: LPCWSTR,
        startup: *mut STARTUPINFOW,
        info: *mut PROCESS_INFORMATION,
    ) -> i32;
    pub fn WaitForSingleObject(h: HANDLE, ms: u32) -> u32;
    pub fn GetExitCodeProcess(h: HANDLE, code: *mut u32) -> i32;
    pub fn TerminateProcess(h: HANDLE, code: u32) -> i32;
    pub fn CreateMutexW(sa: *mut SECURITY_ATTRIBUTES, owner: i32, name: LPCWSTR) -> HANDLE;
    pub fn GetFileAttributesW(name: LPCWSTR) -> u32;
    pub fn CreateDirectoryW(name: LPCWSTR, sa: *mut SECURITY_ATTRIBUTES) -> i32;
    pub fn GetFileSizeEx(h: HANDLE, size: *mut i64) -> i32;
    pub fn SetFilePointerEx(h: HANDLE, distance: i64, new_pos: *mut i64, method: u32) -> i32;
    pub fn MoveFileExW(from: LPCWSTR, to: LPCWSTR, flags: u32) -> i32;
    pub fn DeleteFileW(name: LPCWSTR) -> i32;
    pub fn FreeLibrary(h: HINSTANCE) -> i32;
    pub fn Sleep(ms: u32);
    pub fn BeginUpdateResourceW(file: LPCWSTR, delete_existing: i32) -> HANDLE;
    pub fn UpdateResourceW(
        update: HANDLE,
        typ: LPCWSTR,
        name: LPCWSTR,
        lang: u16,
        data: *const c_void,
        size: u32,
    ) -> i32;
    pub fn EndUpdateResourceW(update: HANDLE, discard: i32) -> i32;
    pub fn GetTickCount() -> u32;
    pub fn LocalFree(mem: *mut c_void) -> *mut c_void;
}

#[link(name = "crypt32")]
extern "system" {
    fn CryptProtectData(
        data_in: *const DATA_BLOB,
        descr: LPCWSTR,
        entropy: *const DATA_BLOB,
        reserved: *mut c_void,
        prompt: *mut c_void,
        flags: u32,
        data_out: *mut DATA_BLOB,
    ) -> i32;
    fn CryptUnprotectData(
        data_in: *const DATA_BLOB,
        descr_out: *mut *mut u16,
        entropy: *const DATA_BLOB,
        reserved: *mut c_void,
        prompt: *mut c_void,
        flags: u32,
        data_out: *mut DATA_BLOB,
    ) -> i32;
}

#[link(name = "user32")]
extern "system" {
    pub fn RegisterClassExW(wc: *const WNDCLASSEXW) -> u16;
    pub fn CreateWindowExW(
        ex_style: u32,
        class_name: LPCWSTR,
        title: LPCWSTR,
        style: u32,
        x: i32,
        y: i32,
        w: i32,
        h: i32,
        parent: HWND,
        menu: HMENU,
        inst: HINSTANCE,
        param: *mut c_void,
    ) -> HWND;
    pub fn DefWindowProcW(hwnd: HWND, msg: u32, wp: WPARAM, lp: LPARAM) -> LRESULT;
    pub fn ShowWindow(hwnd: HWND, cmd: i32) -> i32;
    pub fn UpdateWindow(hwnd: HWND);
    pub fn DestroyWindow(hwnd: HWND) -> i32;
    pub fn PostQuitMessage(code: i32);
    pub fn GetMessageW(msg: *mut MSG, hwnd: HWND, min: u32, max: u32) -> i32;
    pub fn TranslateMessage(msg: *const MSG) -> i32;
    pub fn DispatchMessageW(msg: *const MSG) -> LRESULT;
    pub fn GetClientRect(hwnd: HWND, rect: *mut RECT) -> i32;
    pub fn GetWindowRect(hwnd: HWND, rect: *mut RECT) -> i32;
    pub fn AdjustWindowRectEx(rect: *mut RECT, style: u32, menu: i32, ex_style: u32) -> i32;
    pub fn SetWindowPos(hwnd: HWND, after: HWND, x: i32, y: i32, cx: i32, cy: i32, flags: u32) -> i32;
    pub fn SetWindowTextW(hwnd: HWND, text: LPCWSTR) -> i32;
    pub fn GetSystemMetrics(index: i32) -> i32;
    pub fn SetTimer(hwnd: HWND, id: usize, elapse: u32, func: *mut c_void) -> usize;
    pub fn KillTimer(hwnd: HWND, id: usize) -> i32;
    pub fn LoadIconW(inst: HINSTANCE, name: LPCWSTR) -> HICON;
    pub fn LoadImageW(inst: HINSTANCE, name: LPCWSTR, typ: u32, cx: i32, cy: i32, flags: u32) -> HANDLE;
    pub fn LoadCursorW(inst: HINSTANCE, name: LPCWSTR) -> HCURSOR;
    pub fn SendMessageW(hwnd: HWND, msg: u32, wp: WPARAM, lp: LPARAM) -> LRESULT;
    pub fn PostMessageW(hwnd: HWND, msg: u32, wp: WPARAM, lp: LPARAM) -> i32;
    pub fn SetForegroundWindow(hwnd: HWND) -> i32;
    pub fn IsWindowVisible(hwnd: HWND) -> i32;
    pub fn GetCursorPos(pt: *mut POINT) -> i32;
    pub fn CreatePopupMenu() -> HMENU;
    pub fn AppendMenuW(menu: HMENU, flags: u32, id: usize, text: LPCWSTR) -> i32;
    pub fn TrackPopupMenu(
        menu: HMENU,
        flags: u32,
        x: i32,
        y: i32,
        reserved: i32,
        hwnd: HWND,
        rect: *const RECT,
    ) -> i32;
    pub fn DestroyMenu(menu: HMENU) -> i32;
    pub fn MessageBoxW(hwnd: HWND, text: LPCWSTR, caption: LPCWSTR, flags: u32) -> i32;
    pub fn FindWindowW(class_name: LPCWSTR, window_name: LPCWSTR) -> HWND;
    pub fn SetProcessDPIAware() -> i32;
    pub fn BeginPaint(hwnd: HWND, ps: *mut PAINTSTRUCT) -> HDC;
    pub fn EndPaint(hwnd: HWND, ps: *const PAINTSTRUCT) -> i32;
    pub fn FillRect(hdc: HDC, rect: *const RECT, brush: HBRUSH) -> i32;
    pub fn InvalidateRect(hwnd: HWND, rect: *const RECT, erase: i32) -> i32;
    pub fn SetWindowRgn(hwnd: HWND, rgn: HRGN, redraw: i32) -> i32;
    pub fn IsZoomed(hwnd: HWND) -> i32;
    pub fn IsIconic(hwnd: HWND) -> i32;
    pub fn TrackMouseEvent(tme: *mut TRACKMOUSEEVENT) -> i32;
    pub fn GetSystemMenu(hwnd: HWND, revert: i32) -> HMENU;
    pub fn DrawIconEx(hdc: HDC, x: i32, y: i32, icon: HICON, cx: i32, cy: i32, step: u32, flicker: HBRUSH, flags: u32) -> i32;
    pub fn DrawTextW(hdc: HDC, text: LPCWSTR, len: i32, rect: *mut RECT, format: u32) -> i32;
    pub fn GetForegroundWindow() -> HWND;
    pub fn MonitorFromWindow(hwnd: HWND, flags: u32) -> *mut c_void;
    pub fn GetMonitorInfoW(monitor: *mut c_void, info: *mut MONITORINFO) -> i32;
    pub fn SetLayeredWindowAttributes(hwnd: HWND, key: u32, alpha: u8, flags: u32) -> i32;
    pub fn GetWindowLongW(hwnd: HWND, index: i32) -> i32;
    pub fn SetWindowLongW(hwnd: HWND, index: i32, value: i32) -> i32;
    pub fn GetWindowPlacement(hwnd: HWND, placement: *mut WINDOWPLACEMENT) -> i32;
    pub fn SetWindowPlacement(hwnd: HWND, placement: *const WINDOWPLACEMENT) -> i32;
}

/// 设置窗口整体透明度（0 全透明 / 255 不透明），用于托盘收起与展开动画
pub unsafe fn set_window_alpha(hwnd: HWND, alpha: u8) {
    SetLayeredWindowAttributes(hwnd, 0, alpha, LWA_ALPHA);
}

/// 为窗口启用分层属性（支持透明度动画）
pub unsafe fn enable_window_layered(hwnd: HWND) {
    let ex = GetWindowLongW(hwnd, GWL_EXSTYLE) as u32;
    if ex & WS_EX_LAYERED == 0 {
        SetWindowLongW(hwnd, GWL_EXSTYLE, (ex | WS_EX_LAYERED) as i32);
    }
    SetLayeredWindowAttributes(hwnd, 0, 255, LWA_ALPHA);
}

#[link(name = "gdi32")]
extern "system" {
    pub fn CreateRoundRectRgn(left: i32, top: i32, right: i32, bottom: i32, w: i32, h: i32) -> HRGN;
    pub fn CreateSolidBrush(color: u32) -> HBRUSH;
    pub fn CreatePen(style: i32, width: i32, color: u32) -> *mut c_void;
    pub fn SelectObject(hdc: HDC, obj: *mut c_void) -> *mut c_void;
    pub fn DeleteObject(obj: *mut c_void) -> i32;
    pub fn SetTextColor(hdc: HDC, color: u32) -> u32;
    pub fn SetBkMode(hdc: HDC, mode: i32) -> i32;
    pub fn CreateFontW(
        cHeight: i32,
        cWidth: i32,
        cEscapement: i32,
        cOrientation: i32,
        cWeight: i32,
        bItalic: u32,
        bUnderline: u32,
        bStrikeOut: u32,
        iCharSet: u32,
        iOutPrecision: u32,
        iClipPrecision: u32,
        iQuality: u32,
        iPitchAndFamily: u32,
        face: LPCWSTR,
    ) -> HFONT;
    pub fn MoveToEx(hdc: HDC, x: i32, y: i32, old: *mut POINT) -> i32;
    pub fn LineTo(hdc: HDC, x: i32, y: i32) -> i32;
}

#[link(name = "msimg32")]
extern "system" {
    pub fn GradientFill(
        hdc: HDC,
        vertex: *const TRIVERTEX,
        n_vertex: u32,
        mesh: *const c_void,
        n_mesh: u32,
        mode: u32,
    ) -> i32;
}

#[link(name = "shell32")]
extern "system" {
    pub fn Shell_NotifyIconW(msg: u32, data: *const NOTIFYICONDATAW) -> i32;
    pub fn ShellExecuteW(
        hwnd: HWND,
        op: LPCWSTR,
        file: LPCWSTR,
        params: LPCWSTR,
        dir: LPCWSTR,
        show: i32,
    ) -> HINSTANCE;
    pub fn SHBrowseForFolderW(info: *const BROWSEINFOW) -> *mut c_void;
    pub fn SHGetPathFromIDListW(pidl: *const c_void, path: LPWSTR) -> i32;
}

#[link(name = "ole32")]
extern "system" {
    pub fn CoInitializeEx(reserved: *mut c_void, coinit: u32) -> HRESULT;
    pub fn CoUninitialize();
    pub fn CoTaskMemFree(p: *mut c_void);
}

pub fn wide(s: &str) -> Vec<u16> {
    std::ffi::OsStr::new(s).encode_wide().chain(std::iter::once(0)).collect()
}

pub unsafe fn from_wide(ptr: *const u16) -> String {
    if ptr.is_null() {
        return String::new();
    }
    let mut len = 0usize;
    while *ptr.add(len) != 0 {
        len += 1;
    }
    String::from_utf16_lossy(std::slice::from_raw_parts(ptr, len))
}

pub fn exe_path() -> PathBuf {
    let mut buf = vec![0u16; 4096];
    unsafe {
        let n = GetModuleFileNameW(null_mut(), buf.as_mut_ptr(), buf.len() as u32);
        if n == 0 {
            return PathBuf::new();
        }
        PathBuf::from(String::from_utf16_lossy(&buf[..n as usize]))
    }
}

pub fn exe_dir() -> PathBuf {
    exe_path().parent().map(|p| p.to_path_buf()).unwrap_or_default()
}

pub fn debug_log(msg: &str) {
    if let Ok(path) = std::env::var("XB_DESKTOP_LOG") {
        if !path.trim().is_empty() {
            if let Ok(mut f) = OpenOptions::new().create(true).append(true).open(path) {
                let _ = writeln!(f, "{}", msg);
            }
        }
    }
}

pub fn file_exists(path: &Path) -> bool {
    let w = wide(&path.to_string_lossy());
    unsafe {
        let attr = GetFileAttributesW(w.as_ptr());
        attr != INVALID_FILE_ATTRIBUTES
    }
}

pub fn is_dir(path: &Path) -> bool {
    let w = wide(&path.to_string_lossy());
    unsafe {
        let attr = GetFileAttributesW(w.as_ptr());
        attr != INVALID_FILE_ATTRIBUTES && (attr & FILE_ATTRIBUTE_DIRECTORY) != 0
    }
}

pub fn create_dir_all(dir: &Path) -> Result<(), String> {
    if is_dir(dir) {
        return Ok(());
    }
    if let Some(parent) = dir.parent() {
        if !parent.as_os_str().is_empty() && !is_dir(parent) {
            create_dir_all(parent)?;
        }
    }
    let w = wide(&dir.to_string_lossy());
    unsafe {
        if CreateDirectoryW(w.as_ptr(), null_mut()) == 0 && !is_dir(dir) {
            return Err(format!("无法创建目录：{}", dir.display()));
        }
    }
    Ok(())
}

pub fn move_replace(from: &Path, to: &Path) -> bool {
    let wf = wide(&from.to_string_lossy());
    let wt = wide(&to.to_string_lossy());
    unsafe { MoveFileExW(wf.as_ptr(), wt.as_ptr(), MOVEFILE_REPLACE_EXISTING | MOVEFILE_WRITE_THROUGH) != 0 }
}

pub fn remove_file(path: &Path) {
    let w = wide(&path.to_string_lossy());
    unsafe {
        DeleteFileW(w.as_ptr());
    }
}

pub unsafe fn app_icon() -> HICON {
    let hinst = GetModuleHandleW(null_mut());
    let mut icon = LoadImageW(hinst, 1 as LPCWSTR, IMAGE_ICON, 32, 32, LR_DEFAULTCOLOR);
    if icon.is_null() {
        icon = LoadImageW(hinst, 1 as LPCWSTR, IMAGE_ICON, 16, 16, LR_DEFAULTCOLOR);
    }
    if icon.is_null() {
        icon = LoadIconW(hinst, 1 as LPCWSTR);
    }
    if icon.is_null() {
        icon = LoadIconW(null_mut(), IDI_APPLICATION);
    }
    icon as HICON
}

pub unsafe fn app_icon_small() -> HICON {
    let hinst = GetModuleHandleW(null_mut());
    let mut icon = LoadImageW(hinst, 1 as LPCWSTR, IMAGE_ICON, 16, 16, LR_DEFAULTCOLOR);
    if icon.is_null() {
        icon = app_icon();
    }
    icon as HICON
}

pub unsafe fn apply_window_icon(hwnd: HWND) {
    let big = app_icon();
    let small = app_icon_small();
    if !big.is_null() {
        SendMessageW(hwnd, WM_SETICON, ICON_BIG, big as LPARAM);
    }
    if !small.is_null() {
        SendMessageW(hwnd, WM_SETICON, ICON_SMALL, small as LPARAM);
    }
}

/// 统一的应用显示标题：应用名称 + 版本号（版本号为空时仅显示应用名称）
pub fn format_app_title(name: &str, version: &str) -> String {
    let name = name.trim();
    let name = if name.is_empty() { "xbCode" } else { name };
    let version = version.trim();
    if version.is_empty() {
        name.to_string()
    } else {
        format!("{} {}", name, version)
    }
}

pub struct WindowSpec {
    pub class_name: String,
    pub title: String,
    pub width: i32,
    pub height: i32,
    pub style: u32,
    pub ex_style: u32,
    pub resizable: bool,
    pub custom_chrome: bool,
}

pub unsafe fn create_centered_window(spec: &WindowSpec, wndproc: WNDPROC) -> HWND {
    let hinst = GetModuleHandleW(null_mut());
    let cls = wide(&spec.class_name);
    let wc = WNDCLASSEXW {
        cbSize: std::mem::size_of::<WNDCLASSEXW>() as u32,
        style: 0,
        lpfnWndProc: Some(wndproc),
        cbClsExtra: 0,
        cbWndExtra: 0,
        hInstance: hinst,
        hIcon: app_icon(),
        hCursor: LoadCursorW(null_mut(), IDC_ARROW),
        hbrBackground: null_mut(),
        lpszMenuName: null(),
        lpszClassName: cls.as_ptr(),
        hIconSm: app_icon_small(),
    };
    RegisterClassExW(&wc);
    let (w, h) = if spec.custom_chrome {
        set_chrome(&spec.title, spec.resizable);
        (spec.width, spec.height)
    } else {
        let mut rect = RECT {
            left: 0,
            top: 0,
            right: spec.width,
            bottom: spec.height,
        };
        AdjustWindowRectEx(&mut rect, spec.style, 0, spec.ex_style);
        (rect.right - rect.left, rect.bottom - rect.top)
    };
    let x = (GetSystemMetrics(SM_CXSCREEN) - w) / 2;
    let y = (GetSystemMetrics(SM_CYSCREEN) - h) / 2;
    let title = wide(&spec.title);
    let hwnd = CreateWindowExW(
        spec.ex_style,
        cls.as_ptr(),
        title.as_ptr(),
        spec.style | WS_VISIBLE,
        x,
        y,
        w,
        h,
        null_mut(),
        null_mut(),
        hinst,
        null_mut(),
    );
    apply_window_icon(hwnd);
    if spec.custom_chrome {
        update_chrome_region(hwnd);
    }
    hwnd
}

pub unsafe fn message_loop() {
    let mut msg: MSG = std::mem::zeroed();
    while GetMessageW(&mut msg, null_mut(), 0, 0) > 0 {
        TranslateMessage(&msg);
        DispatchMessageW(&msg);
    }
}

pub unsafe fn client_rect(hwnd: HWND) -> RECT {
    let mut rect = RECT::default();
    GetClientRect(hwnd, &mut rect);
    rect
}

pub unsafe fn show_message_box(text: &str, title: &str, flags: u32) {
    let t = wide(text);
    let c = wide(title);
    MessageBoxW(null_mut(), t.as_ptr(), c.as_ptr(), flags | MB_SETFOREGROUND);
}

pub unsafe fn pick_folder(hwnd: HWND, title: &str) -> Option<String> {
    let title_w = wide(title);
    let mut display = vec![0u16; 1024];
    let info = BROWSEINFOW {
        hwndOwner: hwnd,
        pidlRoot: null_mut(),
        pszDisplayName: display.as_mut_ptr(),
        lpszTitle: title_w.as_ptr(),
        ulFlags: BIF_RETURNONLYFSDIRS | BIF_EDITBOX | BIF_NEWDIALOGSTYLE,
        lpfn: None,
        lParam: 0,
        iImage: 0,
    };
    let pidl = SHBrowseForFolderW(&info);
    if pidl.is_null() {
        return None;
    }
    let mut path_buf = vec![0u16; 1024];
    let ok = SHGetPathFromIDListW(pidl, path_buf.as_mut_ptr());
    CoTaskMemFree(pidl);
    if ok == 0 {
        return None;
    }
    Some(from_wide(path_buf.as_ptr()))
}

pub struct Child {
    pub handle: HANDLE,
    pub pid: u32,
}

impl Child {
    pub fn kill(&self) {
        if !self.handle.is_null() {
            unsafe {
                TerminateProcess(self.handle, 1);
            }
        }
    }
    pub fn close(&mut self) {
        if !self.handle.is_null() {
            unsafe {
                CloseHandle(self.handle);
            }
            self.handle = null_mut();
        }
    }
}

unsafe fn build_cmdline(app: &str, args: &[String]) -> Vec<u16> {
    let mut cmd = String::new();
    cmd.push('"');
    cmd.push_str(app);
    cmd.push('"');
    for a in args {
        cmd.push(' ');
        if a.is_empty() || a.contains(' ') || a.contains('\t') {
            cmd.push('"');
            for ch in a.chars() {
                if ch == '"' {
                    cmd.push_str("\\\"");
                } else {
                    cmd.push(ch);
                }
            }
            cmd.push('"');
        } else {
            cmd.push_str(a);
        }
    }
    cmd.encode_utf16().chain(std::iter::once(0)).collect()
}

fn make_sa(inherit: bool) -> SECURITY_ATTRIBUTES {
    SECURITY_ATTRIBUTES {
        nLength: std::mem::size_of::<SECURITY_ATTRIBUTES>() as u32,
        lpSecurityDescriptor: null_mut(),
        bInheritHandle: if inherit { 1 } else { 0 },
    }
}

/// 启动子进程并捕获合并后的输出，逐行回调；返回退出码
pub fn run_process_capture(
    app: &str,
    args: &[String],
    cwd: &str,
    on_line: &mut dyn FnMut(&str),
) -> Result<i32, String> {
    unsafe {
        let mut sa = make_sa(true);
        let mut read_h: HANDLE = null_mut();
        let mut write_h: HANDLE = null_mut();
        if CreatePipe(&mut read_h, &mut write_h, &mut sa, 0) == 0 {
            return Err("创建管道失败".into());
        }
        SetHandleInformation(read_h, HANDLE_FLAG_INHERIT, 0);
        let mut si: STARTUPINFOW = std::mem::zeroed();
        si.cb = std::mem::size_of::<STARTUPINFOW>() as u32;
        si.dwFlags = STARTF_USESTDHANDLES;
        si.hStdOutput = write_h;
        si.hStdError = write_h;
        si.hStdInput = null_mut();
        let mut pi: PROCESS_INFORMATION = std::mem::zeroed();
        let app_w = wide(app);
        let mut cmd_w = build_cmdline(app, args);
        let cwd_w = wide(cwd);
        let ok = CreateProcessW(
            app_w.as_ptr(),
            cmd_w.as_mut_ptr(),
            null_mut(),
            null_mut(),
            1,
            CREATE_NO_WINDOW,
            null_mut(),
            if cwd.is_empty() { null() } else { cwd_w.as_ptr() },
            &mut si,
            &mut pi,
        );
        CloseHandle(write_h);
        if ok == 0 {
            CloseHandle(read_h);
            return Err(format!("启动进程失败：{}", app));
        }
        // 后台线程读取管道
        let (tx, rx) = std::sync::mpsc::channel::<Vec<u8>>();
        let read_addr = read_h as usize;
        let reader = std::thread::spawn(move || {
            let read_h = read_addr as HANDLE;
            let mut buf = [0u8; 4096];
            loop {
                let mut n: u32 = 0;
                let r = ReadFile(read_h, buf.as_mut_ptr(), buf.len() as u32, &mut n, null_mut());
                if r == 0 || n == 0 {
                    break;
                }
                if tx.send(buf[..n as usize].to_vec()).is_err() {
                    break;
                }
            }
            CloseHandle(read_h);
        });
        let mut pending: Vec<u8> = Vec::new();
        while let Ok(chunk) = rx.recv() {
            for b in chunk {
                if b == b'\n' {
                    let mut line = String::from_utf8_lossy(&pending).to_string();
                    if line.ends_with('\r') {
                        line.pop();
                    }
                    on_line(&line);
                    pending.clear();
                } else {
                    pending.push(b);
                }
            }
        }
        if !pending.is_empty() {
            let line = String::from_utf8_lossy(&pending).to_string();
            on_line(&line);
        }
        let _ = reader.join();
        WaitForSingleObject(pi.hProcess, INFINITE);
        let mut code: u32 = 0;
        GetExitCodeProcess(pi.hProcess, &mut code);
        CloseHandle(pi.hThread);
        CloseHandle(pi.hProcess);
        Ok(code as i32)
    }
}

/// 后台启动子进程，输出重定向到日志文件，返回句柄用于后续结束服务
pub fn spawn_background(
    app: &str,
    args: &[String],
    cwd: &str,
    stdout_file: Option<&Path>,
    stderr_file: Option<&Path>,
) -> Result<Child, String> {
    unsafe {
        let mut out_h: HANDLE = null_mut();
        let mut err_h: HANDLE = null_mut();
        let mut open_ok = true;
        if let Some(p) = stdout_file {
            let w = wide(&p.to_string_lossy());
            let mut sa = make_sa(true);
            out_h = CreateFileW(w.as_ptr(), GENERIC_WRITE, FILE_SHARE_READ | FILE_SHARE_WRITE, &mut sa, CREATE_ALWAYS, FILE_ATTRIBUTE_NORMAL, null_mut());
            if out_h == (-1isize) as HANDLE {
                out_h = null_mut();
                open_ok = false;
            }
        }
        if let Some(p) = stderr_file {
            let w = wide(&p.to_string_lossy());
            let mut sa = make_sa(true);
            err_h = CreateFileW(w.as_ptr(), GENERIC_WRITE, FILE_SHARE_READ | FILE_SHARE_WRITE, &mut sa, CREATE_ALWAYS, FILE_ATTRIBUTE_NORMAL, null_mut());
            if err_h == (-1isize) as HANDLE {
                err_h = null_mut();
                open_ok = false;
            }
        }
        let mut si: STARTUPINFOW = std::mem::zeroed();
        si.cb = std::mem::size_of::<STARTUPINFOW>() as u32;
        let use_redirect = open_ok && (out_h != null_mut() || err_h != null_mut());
        if use_redirect {
            si.dwFlags = STARTF_USESTDHANDLES;
            si.hStdOutput = out_h;
            si.hStdError = if err_h != null_mut() { err_h } else { out_h };
            si.hStdInput = null_mut();
        }
        let mut pi: PROCESS_INFORMATION = std::mem::zeroed();
        let app_w = wide(app);
        let mut cmd_w = build_cmdline(app, args);
        let cwd_w = wide(cwd);
        let ok = CreateProcessW(
            app_w.as_ptr(),
            cmd_w.as_mut_ptr(),
            null_mut(),
            null_mut(),
            if use_redirect { 1 } else { 0 },
            CREATE_NO_WINDOW,
            null_mut(),
            if cwd.is_empty() { null() } else { cwd_w.as_ptr() },
            &mut si,
            &mut pi,
        );
        if out_h != null_mut() {
            CloseHandle(out_h);
        }
        if err_h != null_mut() {
            CloseHandle(err_h);
        }
        if ok == 0 {
            return Err(format!("启动进程失败：{}", app));
        }
        CloseHandle(pi.hThread);
        Ok(Child {
            handle: pi.hProcess,
            pid: pi.dwProcessId,
        })
    }
}

pub fn port_open(port: u16) -> bool {
    let addr = std::net::SocketAddr::from(([127, 0, 0, 1], port));
    std::net::TcpStream::connect_timeout(&addr, std::time::Duration::from_millis(300)).is_ok()
}

pub fn read_text_file(path: &Path) -> Option<String> {
    std::fs::read(path).ok().map(|b| String::from_utf8_lossy(&b).to_string())
}

/// 解析 .env 键值（KEY = VALUE）
pub fn env_value(path: &Path, key: &str) -> Option<String> {
    let content = read_text_file(path)?;
    for line in content.lines() {
        let line = line.trim();
        if line.is_empty() || line.starts_with('#') {
            continue;
        }
        if let Some((k, v)) = line.split_once('=') {
            if k.trim() == key {
                return Some(v.trim().trim_matches('"').to_string());
            }
        }
    }
    None
}

/// 从 nginx.conf 的 proxy_pass 读取端口
pub fn port_from_nginx(conf: &Path) -> Option<u16> {
    let content = read_text_file(conf)?;
    for line in content.lines() {
        if let Some(idx) = line.find("proxy_pass") {
            let rest = &line[idx..];
            if let Some(pos) = rest.find("127.0.0.1:") {
                let digits: String = rest[pos + "127.0.0.1:".len()..]
                    .chars()
                    .take_while(|c| c.is_ascii_digit())
                    .collect();
                if let Ok(p) = digits.parse::<u16>() {
                    return Some(p);
                }
            }
        }
    }
    None
}

pub fn json_escape(s: &str) -> String {
    let mut out = String::with_capacity(s.len() + 8);
    for ch in s.chars() {
        match ch {
            '"' => out.push_str("\\\""),
            '\\' => out.push_str("\\\\"),
            '\n' => out.push_str("\\n"),
            '\r' => out.push_str("\\r"),
            '\t' => out.push_str("\\t"),
            c if (c as u32) < 0x20 => out.push_str(&format!("\\u{:04x}", c as u32)),
            c => out.push(c),
        }
    }
    out
}

pub fn base64_encode(data: &[u8]) -> String {
    const TABLE: &[u8; 64] = b"ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/";
    let mut out = String::with_capacity((data.len() + 2) / 3 * 4);
    let mut i = 0;
    while i < data.len() {
        let b0 = data[i] as u32;
        let b1 = if i + 1 < data.len() { data[i + 1] as u32 } else { 0 };
        let b2 = if i + 2 < data.len() { data[i + 2] as u32 } else { 0 };
        let triple = (b0 << 16) | (b1 << 8) | b2;
        out.push(TABLE[((triple >> 18) & 63) as usize] as char);
        out.push(TABLE[((triple >> 12) & 63) as usize] as char);
        if i + 1 < data.len() {
            out.push(TABLE[((triple >> 6) & 63) as usize] as char);
        } else {
            out.push('=');
        }
        if i + 2 < data.len() {
            out.push(TABLE[(triple & 63) as usize] as char);
        } else {
            out.push('=');
        }
        i += 3;
    }
    out
}

/// 账号密码等敏感配置项的加密前缀（DPAPI 密文的十六进制串）
const SECRET_PREFIX: &str = "dpapi:";
/// 加解密附加熵，避免同机其他程序直接调用无熵 DPAPI 解开本应用配置
const SECRET_ENTROPY: &[u8] = b"xbCode.Desktop.AutoLogin.v1";
const CRYPTPROTECT_UI_FORBIDDEN: u32 = 0x1;
const CRYPTPROTECT_LOCAL_MACHINE: u32 = 0x4;

fn hex_encode(bytes: &[u8]) -> String {
    const HEX: &[u8; 16] = b"0123456789abcdef";
    let mut out = String::with_capacity(bytes.len() * 2);
    for &b in bytes {
        out.push(HEX[(b >> 4) as usize] as char);
        out.push(HEX[(b & 0x0F) as usize] as char);
    }
    out
}

fn hex_decode(text: &str) -> Option<Vec<u8>> {
    let bytes = text.as_bytes();
    if bytes.is_empty() || bytes.len() % 2 != 0 {
        return None;
    }
    let val = |c: u8| -> Option<u8> {
        match c {
            b'0'..=b'9' => Some(c - b'0'),
            b'a'..=b'f' => Some(c - b'a' + 10),
            b'A'..=b'F' => Some(c - b'A' + 10),
            _ => None,
        }
    };
    let mut out = Vec::with_capacity(bytes.len() / 2);
    for pair in bytes.chunks(2) {
        out.push((val(pair[0])? << 4) | val(pair[1])?);
    }
    Some(out)
}

/// 使用 Windows DPAPI（本机范围）加密敏感配置值，返回带前缀的密文；空串原样返回
pub fn encrypt_secret(plain: &str) -> String {
    if plain.is_empty() {
        return String::new();
    }
    let mut entropy = DATA_BLOB {
        cbData: SECRET_ENTROPY.len() as u32,
        pbData: SECRET_ENTROPY.as_ptr() as *mut u8,
    };
    let mut input = DATA_BLOB {
        cbData: plain.len() as u32,
        pbData: plain.as_ptr() as *mut u8,
    };
    let mut output = DATA_BLOB {
        cbData: 0,
        pbData: null_mut(),
    };
    let ok = unsafe {
        CryptProtectData(
            &input,
            null(),
            &entropy,
            null_mut(),
            null_mut(),
            CRYPTPROTECT_UI_FORBIDDEN | CRYPTPROTECT_LOCAL_MACHINE,
            &mut output,
        )
    };
    if ok == 0 || output.pbData.is_null() || output.cbData == 0 {
        return String::new();
    }
    let hex = unsafe { hex_encode(std::slice::from_raw_parts(output.pbData, output.cbData as usize)) };
    unsafe {
        LocalFree(output.pbData as *mut c_void);
    }
    format!("{}{}", SECRET_PREFIX, hex)
}

/// 解密由 encrypt_secret 生成的密文；无前缀按旧版明文配置原样返回，便于自动迁移
pub fn decrypt_secret(stored: &str) -> String {
    if stored.is_empty() {
        return String::new();
    }
    if !stored.starts_with(SECRET_PREFIX) {
        return stored.to_string();
    }
    let bytes = match hex_decode(&stored[SECRET_PREFIX.len()..]) {
        Some(b) => b,
        None => return String::new(),
    };
    let mut entropy = DATA_BLOB {
        cbData: SECRET_ENTROPY.len() as u32,
        pbData: SECRET_ENTROPY.as_ptr() as *mut u8,
    };
    let mut input = DATA_BLOB {
        cbData: bytes.len() as u32,
        pbData: bytes.as_ptr() as *mut u8,
    };
    let mut output = DATA_BLOB {
        cbData: 0,
        pbData: null_mut(),
    };
    let ok = unsafe {
        CryptUnprotectData(
            &input,
            null_mut(),
            &entropy,
            null_mut(),
            null_mut(),
            CRYPTPROTECT_UI_FORBIDDEN,
            &mut output,
        )
    };
    if ok == 0 || output.pbData.is_null() || output.cbData == 0 {
        return String::new();
    }
    let plain = unsafe {
        let slice = std::slice::from_raw_parts(output.pbData, output.cbData as usize);
        String::from_utf8_lossy(slice).to_string()
    };
    unsafe {
        LocalFree(output.pbData as *mut c_void);
    }
    plain
}

pub fn copy_utf8_to_wide_buf(s: &str, buf: &mut [u16]) {
    for (i, ch) in s.encode_utf16().take(buf.len().saturating_sub(1)).enumerate() {
        buf[i] = ch;
    }
}

/// 通过 PowerShell 创建桌面与开始菜单快捷方式（隐藏窗口执行，失败忽略）
pub fn create_shortcuts(target: &Path, cwd: &Path, icon: &Path, desc: &str, shortcut_name: &str) {
    let label = shortcut_name.trim();
    let lnk_file = if label.is_empty() {
        "xbCode 管理后台.lnk".to_string()
    } else {
        format!("{}.lnk", label)
    };
    let esc = |s: &str| s.replace('\'', "''");
    let make_lnk = |folder: &str, name: &str| {
        format!(
            "$lnk=Join-Path ([Environment]::GetFolderPath('{folder}')) '{name}';$s=$ws.CreateShortcut($lnk);$s.TargetPath='{target}';$s.WorkingDirectory='{cwd}';$s.IconLocation='{icon},0';$s.Description='{desc}';$s.Save();",
            folder = folder,
            name = esc(name),
            target = esc(&target.to_string_lossy()),
            cwd = esc(&cwd.to_string_lossy()),
            icon = esc(&icon.to_string_lossy()),
            desc = esc(desc),
        )
    };
    let script = format!(
        "$ws=New-Object -ComObject WScript.Shell;try{{{}}}catch{{}}",
        format!(
            "{}{}",
            make_lnk("Desktop", &lnk_file),
            make_lnk("Programs", &lnk_file),
        ),
    );
    let sysroot = std::env::var("SystemRoot").unwrap_or_else(|_| "C:\\Windows".to_string());
    let ps_full = format!("{}/System32/WindowsPowerShell/v1.0/powershell.exe", sysroot.replace('\\', "/"));
    let ps = if std::path::Path::new(&ps_full).is_file() {
        ps_full
    } else {
        "powershell.exe".to_string()
    };
    let args = vec![
        "-NoProfile".to_string(),
        "-NonInteractive".to_string(),
        "-ExecutionPolicy".to_string(),
        "Bypass".to_string(),
        "-WindowStyle".to_string(),
        "Hidden".to_string(),
        "-Command".to_string(),
        script,
    ];
    unsafe {
        let mut si: STARTUPINFOW = std::mem::zeroed();
        si.cb = std::mem::size_of::<STARTUPINFOW>() as u32;
        si.dwFlags = STARTF_USESHOWWINDOW;
        si.wShowWindow = 0;
        let mut pi: PROCESS_INFORMATION = std::mem::zeroed();
        let app_w = wide(&ps);
        let mut cmd_w = build_cmdline(&ps, &args);
        let app_ptr = if ps.contains('/') { app_w.as_ptr() } else { null() };
        let ok = CreateProcessW(
            app_ptr,
            cmd_w.as_mut_ptr(),
            null_mut(),
            null_mut(),
            0,
            CREATE_NO_WINDOW,
            null_mut(),
            null(),
            &mut si,
            &mut pi,
        );
        if ok != 0 {
            WaitForSingleObject(pi.hProcess, 10000);
            CloseHandle(pi.hThread);
            CloseHandle(pi.hProcess);
        } else {
            debug_log(&format!("[desktop] powershell start failed err={}", GetLastError()));
        }
    }
}

/// 删除桌面与开始菜单指定名称的快捷方式（应用改名更新时清理旧快捷方式）
pub fn remove_shortcuts(names: &[String]) {
    if names.is_empty() {
        return;
    }
    let esc = |s: &str| s.replace('\'', "''");
    let items: Vec<String> = names.iter().map(|n| format!("'{}'", esc(n))).collect();
    let script = format!(
        "$names=@({});foreach($f in @([Environment]::GetFolderPath('Desktop'),[Environment]::GetFolderPath('Programs'))){{foreach($n in $names){{$p=Join-Path $f $n;if(Test-Path -LiteralPath $p){{Remove-Item -LiteralPath $p -Force -ErrorAction SilentlyContinue}}}}}}",
        items.join(",")
    );
    let sysroot = std::env::var("SystemRoot").unwrap_or_else(|_| "C:\\Windows".to_string());
    let ps_full = format!("{}/System32/WindowsPowerShell/v1.0/powershell.exe", sysroot.replace('\\', "/"));
    let ps = if std::path::Path::new(&ps_full).is_file() {
        ps_full
    } else {
        "powershell.exe".to_string()
    };
    let args = vec![
        "-NoProfile".to_string(),
        "-NonInteractive".to_string(),
        "-ExecutionPolicy".to_string(),
        "Bypass".to_string(),
        "-WindowStyle".to_string(),
        "Hidden".to_string(),
        "-Command".to_string(),
        script,
    ];
    let _ = run_process_capture(&ps, &args, "", &mut |_| {});
}

pub fn shell_open(url: &str) {
    let w = wide(url);
    unsafe {
        ShellExecuteW(null_mut(), wide("open").as_ptr(), w.as_ptr(), null(), null(), SW_SHOWNORMAL);
    }
}


// ============================================================================
// 自绘窗口边框与标题栏（无边框窗口 + 渐变标题栏 + 圆角窗体）
// ============================================================================

struct ChromeInfo {
    title: String,
    resizable: bool,
    hover: u32,
    pressed: u32,
}

static CHROME: Mutex<Option<ChromeInfo>> = Mutex::new(None);
static CHROME_SETTINGS_ENABLED: AtomicBool = AtomicBool::new(false);
static CHROME_SETTINGS_HANDLER: Mutex<Option<fn()>> = Mutex::new(None);
static CHROME_REFRESH_ENABLED: AtomicBool = AtomicBool::new(false);
static CHROME_REFRESH_HANDLER: Mutex<Option<fn()>> = Mutex::new(None);
static CHROME_THEME: Mutex<(u32, u32, u32)> = Mutex::new((15, 106, 214));

/// 设置标题栏主题色（RGB）
pub fn set_theme_color(r: u32, g: u32, b: u32) {
    if let Ok(mut guard) = CHROME_THEME.lock() {
        *guard = (r.min(255), g.min(255), b.min(255));
    }
}

fn current_theme() -> (u32, u32, u32) {
    CHROME_THEME.lock().map(|g| *g).unwrap_or((15, 106, 214))
}

/// 在标题栏启用设置齿轮按钮，点击时触发回调
pub fn set_chrome_settings(handler: Option<fn()>) {
    CHROME_SETTINGS_ENABLED.store(handler.is_some(), Ordering::SeqCst);
    if let Ok(mut guard) = CHROME_SETTINGS_HANDLER.lock() {
        *guard = handler;
    }
}

fn chrome_settings_enabled() -> bool {
    CHROME_SETTINGS_ENABLED.load(Ordering::SeqCst)
}

/// 在标题栏齿轮按钮左侧启用刷新按钮，点击时触发回调
pub fn set_chrome_refresh(handler: Option<fn()>) {
    CHROME_REFRESH_ENABLED.store(handler.is_some(), Ordering::SeqCst);
    if let Ok(mut guard) = CHROME_REFRESH_HANDLER.lock() {
        *guard = handler;
    }
}

fn chrome_refresh_enabled() -> bool {
    CHROME_REFRESH_ENABLED.load(Ordering::SeqCst)
}

fn rgb(r: u32, g: u32, b: u32) -> u32 {
    (r & 0xFF) | ((g & 0xFF) << 8) | ((b & 0xFF) << 16)
}

pub unsafe fn set_chrome(title: &str, resizable: bool) {
    *CHROME.lock().unwrap() = Some(ChromeInfo {
        title: title.to_string(),
        resizable,
        hover: 0,
        pressed: 0,
    });
}

fn chrome_enabled() -> bool {
    CHROME.lock().map(|g| g.is_some()).unwrap_or(false)
}

fn chrome_button_at(width: i32, resizable: bool, x: i32, y: i32) -> u32 {
    if y < 0 || y >= TITLEBAR_HEIGHT || x < 0 || x >= width {
        return 0;
    }
    let mut right = width;
    let close_left = right - 46;
    if x >= close_left && x < right {
        return CHROME_CLOSE;
    }
    right = close_left;
    if resizable {
        let max_left = right - 46;
        if x >= max_left && x < right {
            return CHROME_MAX;
        }
        right = max_left;
    }
    let min_left = right - 46;
    if x >= min_left && x < right {
        return CHROME_MIN;
    }
    right = min_left;
    if chrome_settings_enabled() {
        let settings_left = right - 46;
        if x >= settings_left && x < right {
            return CHROME_SETTINGS;
        }
        right = settings_left;
    }
    if chrome_refresh_enabled() {
        let refresh_left = right - 46;
        if x >= refresh_left && x < right {
            return CHROME_REFRESH;
        }
    }
    0
}

unsafe fn chrome_local_cursor(hwnd: HWND, lp: LPARAM) -> (i32, i32) {
    let sx = (lp & 0xFFFF) as i16 as i32;
    let sy = ((lp >> 16) & 0xFFFF) as i16 as i32;
    let mut rect = RECT::default();
    GetWindowRect(hwnd, &mut rect);
    (sx - rect.left, sy - rect.top)
}

pub unsafe fn update_chrome_region(hwnd: HWND) {
    if IsZoomed(hwnd) != 0 {
        SetWindowRgn(hwnd, null_mut(), 1);
        return;
    }
    let mut rect = RECT::default();
    if GetWindowRect(hwnd, &mut rect) == 0 {
        return;
    }
    let w = rect.right - rect.left;
    let h = rect.bottom - rect.top;
    if w <= 0 || h <= 0 {
        return;
    }
    let rgn = CreateRoundRectRgn(0, 0, w + 1, h + 1, 18, 18);
    if !rgn.is_null() {
        SetWindowRgn(hwnd, rgn, 1);
    }
}

unsafe fn chrome_perform(hwnd: HWND, cmd: u32) {
    match cmd {
        CHROME_MIN => {
            ShowWindow(hwnd, SW_MINIMIZE);
        }
        CHROME_MAX => {
            if IsZoomed(hwnd) != 0 {
                ShowWindow(hwnd, SW_RESTORE);
            } else {
                ShowWindow(hwnd, SW_MAXIMIZE);
            }
        }
        CHROME_CLOSE => {
            PostMessageW(hwnd, WM_CLOSE, 0, 0);
        }
        CHROME_SETTINGS => {
            let handler = CHROME_SETTINGS_HANDLER.lock().ok().and_then(|g| *g);
            if let Some(handler) = handler {
                handler();
            }
        }
        CHROME_REFRESH => {
            let handler = CHROME_REFRESH_HANDLER.lock().ok().and_then(|g| *g);
            if let Some(handler) = handler {
                handler();
            }
        }
        _ => {}
    }
}

unsafe fn paint_chrome(hwnd: HWND) {
    let (title, resizable, hover, pressed) = {
        let guard = CHROME.lock().unwrap();
        match guard.as_ref() {
            Some(info) => (info.title.clone(), info.resizable, info.hover, info.pressed),
            None => return,
        }
    };
    let mut ps: PAINTSTRUCT = std::mem::zeroed();
    let hdc = BeginPaint(hwnd, &mut ps);
    if hdc.is_null() {
        return;
    }
    let mut rc = RECT::default();
    GetClientRect(hwnd, &mut rc);
    let width = rc.right - rc.left;
    if width <= 0 {
        EndPaint(hwnd, &ps);
        return;
    }
    // 整体底色（同时作为内容区 1px 外边框颜色）
    let (tr, tg, tb) = current_theme();
    let border_brush = CreateSolidBrush(rgb(
        tr + (255 - tr) * 3 / 4,
        tg + (255 - tg) * 3 / 4,
        tb + (255 - tb) * 3 / 4,
    ));
    FillRect(hdc, &rc, border_brush);
    DeleteObject(border_brush as *mut c_void);

    // 标题栏渐变（由主题色推导深色到主题色）
    let bar = RECT {
        left: 0,
        top: 0,
        right: width,
        bottom: TITLEBAR_HEIGHT,
    };
    let verts = [
        TRIVERTEX {
            x: 0,
            y: 0,
            Red: ((tr * 52 / 100) << 8) as u16,
            Green: ((tg * 40 / 100) << 8) as u16,
            Blue: ((tb * 52 / 100) << 8) as u16,
            Alpha: 0,
        },
        TRIVERTEX {
            x: width,
            y: TITLEBAR_HEIGHT,
            Red: (tr << 8) as u16,
            Green: (tg << 8) as u16,
            Blue: (tb << 8) as u16,
            Alpha: 0,
        },
    ];
    let rects = [GRADIENT_RECT {
        UpperLeft: 0,
        LowerRight: 1,
    }];
    GradientFill(
        hdc,
        verts.as_ptr(),
        2,
        rects.as_ptr() as *const c_void,
        1,
        0,
    );
    // 标题栏底部细分割线
    let line_pen = CreatePen(0, 1, rgb(tr * 35 / 100, tg * 35 / 100, tb * 35 / 100));
    let old_pen = SelectObject(hdc, line_pen);
    MoveToEx(hdc, 0, TITLEBAR_HEIGHT - 1, null_mut());
    LineTo(hdc, width, TITLEBAR_HEIGHT - 1);
    SelectObject(hdc, old_pen);
    DeleteObject(line_pen);

    // 图标
    let icon = app_icon_small();
    if !icon.is_null() {
        DrawIconEx(hdc, 15, (TITLEBAR_HEIGHT - 16) / 2, icon, 16, 16, 0, null_mut(), 3);
    }

    // 标题文字
    let font_face = wide("Microsoft YaHei UI");
    let font = CreateFontW(-15, 0, 0, 0, 600, 0, 0, 0, 1, 0, 0, 5, 0, font_face.as_ptr());
    if !font.is_null() {
        let old_font = SelectObject(hdc, font as *mut c_void);
        SetBkMode(hdc, 1);
        SetTextColor(hdc, rgb(255, 255, 255));
        let mut title_reserved = 144;
        if chrome_settings_enabled() {
            title_reserved += 46;
        }
        if chrome_refresh_enabled() {
            title_reserved += 46;
        }
        let mut trc = RECT {
            left: 41,
            top: 0,
            right: width - title_reserved,
            bottom: TITLEBAR_HEIGHT,
        };
        let tw = wide(&title);
        DrawTextW(
            hdc,
            tw.as_ptr(),
            -1,
            &mut trc,
            0x00000020 | 0x00000004 | 0x00008000 | 0x00000800,
        );
        SelectObject(hdc, old_font);
        DeleteObject(font as *mut c_void);
    }

    // 按钮区域与图标字形
    let glyph_face = wide("Segoe MDL2 Assets");
    let glyph_font = CreateFontW(-11, 0, 0, 0, 400, 0, 0, 0, 1, 0, 0, 5, 0, glyph_face.as_ptr());
    let mut buttons: Vec<(u32, i32, i32)> = Vec::new();
    let mut right = width;
    let close_left = right - 46;
    buttons.push((CHROME_CLOSE, close_left, right));
    right = close_left;
    if resizable {
        let max_left = right - 46;
        buttons.push((CHROME_MAX, max_left, right));
        right = max_left;
    }
    let min_left = right - 46;
    buttons.push((CHROME_MIN, min_left, right));
    right = min_left;
    if chrome_settings_enabled() {
        let settings_left = right - 46;
        buttons.push((CHROME_SETTINGS, settings_left, right));
        right = settings_left;
    }
    if chrome_refresh_enabled() {
        let refresh_left = right - 46;
        buttons.push((CHROME_REFRESH, refresh_left, right));
    }

    for (cmd, left, right_edge) in buttons {
        let hot = hover == cmd;
        let down = pressed == cmd && hot;
        let b_rect = RECT {
            left,
            top: 0,
            right: right_edge,
            bottom: TITLEBAR_HEIGHT,
        };
        let bg = if cmd == CHROME_CLOSE {
            if down {
                Some(rgb(196, 14, 30))
            } else if hot {
                Some(rgb(232, 17, 35))
            } else {
                None
            }
        } else if down {
            Some(rgb(tr * 72 / 100, tg * 72 / 100, tb * 72 / 100))
        } else if hot {
            Some(rgb(
                (tr + 30).min(255),
                (tg + 30).min(255),
                (tb + 30).min(255),
            ))
        } else {
            None
        };
        if let Some(color) = bg {
            let brush = CreateSolidBrush(color);
            FillRect(hdc, &b_rect, brush);
            DeleteObject(brush as *mut c_void);
        }
        let glyph: u16 = match cmd {
            CHROME_MIN => 0xE921,
            CHROME_MAX => {
                if IsZoomed(hwnd) != 0 {
                    0xE923
                } else {
                    0xE922
                }
            }
            CHROME_CLOSE => 0xE8BB,
            CHROME_SETTINGS => 0xE713,
            CHROME_REFRESH => 0xE72C,
            _ => 0,
        };
        if glyph != 0 {
            if !glyph_font.is_null() {
                let old_font = SelectObject(hdc, glyph_font as *mut c_void);
                SetBkMode(hdc, 1);
                SetTextColor(hdc, rgb(255, 255, 255));
                let gbuf = [glyph, 0u16];
                let mut grc = RECT {
                    left,
                    top: 0,
                    right: right_edge,
                    bottom: TITLEBAR_HEIGHT,
                };
                DrawTextW(hdc, gbuf.as_ptr(), 1, &mut grc, 0x00000001 | 0x00000004 | 0x00000020 | 0x00000800);
                SelectObject(hdc, old_font);
            }
        }
    }
    if !glyph_font.is_null() {
        DeleteObject(glyph_font as *mut c_void);
    }
    // 保持 bar 被引用以避免未使用警告
    let _ = bar;
    EndPaint(hwnd, &ps);
}

fn set_chrome_hover(value: u32) -> bool {
    if let Ok(mut guard) = CHROME.lock() {
        if let Some(info) = guard.as_mut() {
            if info.hover != value {
                info.hover = value;
                return true;
            }
        }
    }
    false
}

fn chrome_state() -> (bool, u32) {
    if let Ok(guard) = CHROME.lock() {
        if let Some(info) = guard.as_ref() {
            return (info.resizable, info.pressed);
        }
    }
    (false, 0)
}

unsafe fn invalidate_titlebar(hwnd: HWND) {
    let mut rc = RECT::default();
    GetClientRect(hwnd, &mut rc);
    rc.bottom = TITLEBAR_HEIGHT;
    InvalidateRect(hwnd, &rc, 0);
}

pub unsafe fn chrome_on_message(hwnd: HWND, msg: u32, wp: WPARAM, lp: LPARAM) -> Option<LRESULT> {
    if !chrome_enabled() {
        return None;
    }
    match msg {
        WM_NCCALCSIZE => {
            if wp != 0 {
                Some(0)
            } else {
                None
            }
        }
        WM_NCACTIVATE => Some(1),
        WM_ERASEBKGND => Some(1),
        WM_NCHITTEST => {
            let mut rc = RECT::default();
            GetClientRect(hwnd, &mut rc);
            let width = rc.right - rc.left;
            let mut wr = RECT::default();
            GetWindowRect(hwnd, &mut wr);
            let height = wr.bottom - wr.top;
            let (x, y) = chrome_local_cursor(hwnd, lp);
            let (resizable, _) = chrome_state();
            if resizable {
                let border = 6;
                let left = x < border;
                let right = x >= width - border;
                let top = y < border;
                let bottom = y >= height - border;
                if top && left {
                    return Some(HTTOPLEFT_HIT);
                }
                if top && right {
                    return Some(HTTOPRIGHT_HIT);
                }
                if bottom && left {
                    return Some(HTBOTTOMLEFT_HIT);
                }
                if bottom && right {
                    return Some(HTBOTTOMRIGHT_HIT);
                }
                if left {
                    return Some(HTLEFT_HIT);
                }
                if right {
                    return Some(HTRIGHT_HIT);
                }
                if top {
                    return Some(HTTOP_HIT);
                }
                if bottom {
                    return Some(HTBOTTOM_HIT);
                }
            }
            if y >= 0 && y < TITLEBAR_HEIGHT && chrome_button_at(width, resizable, x, y) == 0 {
                return Some(HTCAPTION);
            }
            Some(HTCLIENT_HIT)
        }
        WM_NCRBUTTONUP => {
            if wp == HTCAPTION as usize {
                let menu = GetSystemMenu(hwnd, 0);
                if !menu.is_null() {
                    let mut pt = POINT::default();
                    GetCursorPos(&mut pt);
                    SetForegroundWindow(hwnd);
                    TrackPopupMenu(menu, TPM_RIGHTBUTTON | TPM_LEFTALIGN, pt.x, pt.y, 0, hwnd, null());
                    PostMessageW(hwnd, 0, 0, 0);
                }
            }
            Some(0)
        }
        WM_SIZE => {
            update_chrome_region(hwnd);
            InvalidateRect(hwnd, null(), 0);
            None
        }
        WM_PAINT => {
            paint_chrome(hwnd);
            Some(0)
        }
        WM_MOUSEMOVE => {
            let x = (lp & 0xFFFF) as i16 as i32;
            let y = ((lp >> 16) & 0xFFFF) as i16 as i32;
            let mut rc = RECT::default();
            GetClientRect(hwnd, &mut rc);
            let width = rc.right - rc.left;
            let (resizable, _) = chrome_state();
            let btn = chrome_button_at(width, resizable, x, y);
            let mut tme = TRACKMOUSEEVENT {
                cbSize: std::mem::size_of::<TRACKMOUSEEVENT>() as u32,
                dwFlags: 2,
                hwndTrack: hwnd,
                dwHoverTime: 0,
            };
            TrackMouseEvent(&mut tme);
            if set_chrome_hover(btn) {
                invalidate_titlebar(hwnd);
            }
            Some(0)
        }
        WM_NCMOUSEMOVE => {
            let (x, y) = chrome_local_cursor(hwnd, lp);
            let mut rc = RECT::default();
            GetClientRect(hwnd, &mut rc);
            let width = rc.right - rc.left;
            let (resizable, _) = chrome_state();
            let btn = chrome_button_at(width, resizable, x, y);
            if set_chrome_hover(btn) {
                invalidate_titlebar(hwnd);
            }
            None
        }
        WM_MOUSELEAVE => {
            if let Ok(mut guard) = CHROME.lock() {
                if let Some(info) = guard.as_mut() {
                    info.hover = 0;
                    info.pressed = 0;
                }
            }
            invalidate_titlebar(hwnd);
            Some(0)
        }
        WM_LBUTTONDOWN => {
            let x = (lp & 0xFFFF) as i16 as i32;
            let y = ((lp >> 16) & 0xFFFF) as i16 as i32;
            let mut rc = RECT::default();
            GetClientRect(hwnd, &mut rc);
            let width = rc.right - rc.left;
            let (resizable, _) = chrome_state();
            let btn = chrome_button_at(width, resizable, x, y);
            if btn != 0 {
                if let Ok(mut guard) = CHROME.lock() {
                    if let Some(info) = guard.as_mut() {
                        info.hover = btn;
                        info.pressed = btn;
                    }
                }
                invalidate_titlebar(hwnd);
                Some(0)
            } else {
                None
            }
        }
        WM_LBUTTONUP => {
            let (_, pressed) = chrome_state();
            if pressed != 0 {
                let mut hover = 0u32;
                if let Ok(mut guard) = CHROME.lock() {
                    if let Some(info) = guard.as_mut() {
                        hover = info.hover;
                        info.pressed = 0;
                    }
                }
                invalidate_titlebar(hwnd);
                if hover == pressed {
                    chrome_perform(hwnd, pressed);
                }
                Some(0)
            } else {
                None
            }
        }
        WM_CAPTURECHANGED => {
            if let Ok(mut guard) = CHROME.lock() {
                if let Some(info) = guard.as_mut() {
                    info.pressed = 0;
                }
            }
            Some(0)
        }
        _ => None,
    }
}
