// xbCode 卸载程序（Rust + WebView2 精美界面）
// 运行后弹出确认界面，确认后停止服务进程、清理快捷方式并删除安装目录
#![windows_subsystem = "windows"]
#![allow(non_snake_case, non_camel_case_types, dead_code)]

mod webview;
mod win;

use std::os::windows::ffi::OsStrExt;
use std::os::windows::process::CommandExt;
use std::path::{Path, PathBuf};
use std::process::Command;
use std::ptr::null_mut;
use std::sync::atomic::{AtomicU32, AtomicUsize, Ordering};
use std::sync::Mutex;
use std::time::Duration;

use win::*;

const UI_HTML: &str = include_str!("ui/uninstaller.html");
const LOADER_DLL: &[u8] = include_bytes!("../lib/WebView2Loader.dll");
const WM_UI_EVENT: u32 = WM_APP + 1;

const STATE_CONFIRM: u32 = 0;
const STATE_RUNNING: u32 = 1;
const STATE_DONE: u32 = 2;
const STATE_FAILED: u32 = 3;

const MB_YESNO: u32 = 0x00000004;
const MB_ICONQUESTION: u32 = 0x00000020;
const MB_ICONWARNING: u32 = 0x00000030;
const MB_DEFBUTTON2: u32 = 0x00000100;
const IDYES: i32 = 6;

const TH32CS_SNAPPROCESS: u32 = 0x00000002;
const PROCESS_TERMINATE: u32 = 0x0001;
const PROCESS_QUERY_LIMITED_INFORMATION: u32 = 0x1000;

static HWND_STATE: AtomicUsize = AtomicUsize::new(0);
static UI_STATE: AtomicU32 = AtomicU32::new(STATE_CONFIRM);
static UI_QUEUE: Mutex<Vec<String>> = Mutex::new(Vec::new());
static INSTALL_DIR: Mutex<String> = Mutex::new(String::new());
static APP_NAME: Mutex<String> = Mutex::new(String::new());
static APP_VERSION: Mutex<String> = Mutex::new(String::new());

#[repr(C)]
struct PROCESSENTRY32W {
    dwSize: u32,
    cntUsage: u32,
    th32ProcessID: u32,
    th32DefaultHeapID: usize,
    th32ModuleID: u32,
    cntThreads: u32,
    th32ParentProcessID: u32,
    pcPriClassBase: i32,
    dwFlags: u32,
    szExeFile: [u16; 260],
}

extern "system" {
    fn GetCurrentProcessId() -> u32;
    fn CreateToolhelp32Snapshot(flags: u32, pid: u32) -> HANDLE;
    fn Process32FirstW(snapshot: HANDLE, entry: *mut PROCESSENTRY32W) -> i32;
    fn Process32NextW(snapshot: HANDLE, entry: *mut PROCESSENTRY32W) -> i32;
    fn OpenProcess(access: u32, inherit: i32, pid: u32) -> HANDLE;
    fn QueryFullProcessImageNameW(h: HANDLE, flags: u32, buf: LPWSTR, len: *mut u32) -> i32;
    fn TerminateProcess(h: HANDLE, code: u32) -> i32;
    fn CloseHandle(h: HANDLE) -> i32;
}

fn wide(s: &str) -> Vec<u16> {
    std::ffi::OsStr::new(s).encode_wide().chain(std::iter::once(0)).collect()
}

fn normalize_path_text(p: &str) -> String {
    let mut s = p.trim().to_string();
    if let Some(rest) = s.strip_prefix("\\\\?\\") {
        s = rest.to_string();
    }
    s.replace('/', "\\").trim_end_matches('\\').to_lowercase()
}

fn app_display_name() -> String {
    let v = APP_NAME.lock().map(|g| g.clone()).unwrap_or_default();
    let v = v.trim().to_string();
    if v.is_empty() { "xbCode".to_string() } else { v }
}

fn app_display_title() -> String {
    let version = APP_VERSION.lock().map(|g| g.trim().to_string()).unwrap_or_default();
    format_app_title(&app_display_name(), &version)
}

fn temp_ui_dir() -> PathBuf {
    std::env::temp_dir().join(format!("xb-uninstall-ui-{}", std::process::id()))
}

fn send_ui(payload: String) {
    if let Ok(mut q) = UI_QUEUE.lock() {
        q.push(payload);
    }
    let hwnd = HWND_STATE.load(Ordering::SeqCst) as HWND;
    if !hwnd.is_null() {
        unsafe {
            PostMessageW(hwnd, WM_UI_EVENT, 0, 0);
        }
    }
}

fn send_step(key: &str, text: &str) {
    send_ui(format!(
        "{{\"event\":\"step\",\"key\":\"{}\",\"text\":\"{}\"}}",
        key,
        json_escape(text)
    ));
}

// ---------------------------------------------------------------------------
// 进程终止 / 快捷方式与数据清理
// ---------------------------------------------------------------------------

fn kill_processes_in_dir(dir: &Path) {
    let dir_key = normalize_path_text(&dir.to_string_lossy());
    if dir_key.is_empty() {
        return;
    }
    let my_pid = unsafe { GetCurrentProcessId() };
    for _round in 0..2 {
        unsafe {
            let snap = CreateToolhelp32Snapshot(TH32CS_SNAPPROCESS, 0);
            if snap.is_null() || snap == (-1isize) as HANDLE {
                return;
            }
            let mut entry: PROCESSENTRY32W = std::mem::zeroed();
            entry.dwSize = std::mem::size_of::<PROCESSENTRY32W>() as u32;
            let mut ok = Process32FirstW(snap, &mut entry);
            while ok != 0 {
                let pid = entry.th32ProcessID;
                if pid != 0 && pid != 4 && pid != my_pid {
                    let h = OpenProcess(PROCESS_TERMINATE | PROCESS_QUERY_LIMITED_INFORMATION, 0, pid);
                    if !h.is_null() {
                        let mut buf = vec![0u16; 1024];
                        let mut len = buf.len() as u32;
                        if QueryFullProcessImageNameW(h, 0, buf.as_mut_ptr(), &mut len) != 0 {
                            let path = String::from_utf16_lossy(&buf[..len as usize]);
                            let lower = normalize_path_text(&path);
                            if lower.starts_with(&(dir_key.clone() + "\\")) {
                                TerminateProcess(h, 0);
                            }
                        }
                        CloseHandle(h);
                    }
                }
                ok = Process32NextW(snap, &mut entry);
            }
            CloseHandle(snap);
        }
        std::thread::sleep(Duration::from_millis(350));
    }
}

fn remove_shortcuts() {
    let app = app_display_name();
    let mut names = vec![
        format!("{} 管理后台.lnk", app),
        "xbCode 管理后台.lnk".to_string(),
        format!("{}.lnk", app),
    ];
    names.dedup();
    if let Ok(profile) = std::env::var("USERPROFILE") {
        let desktop_dir = PathBuf::from(&profile).join("Desktop");
        for name in &names {
            let _ = std::fs::remove_file(desktop_dir.join(name));
        }
    }
    if let Ok(appdata) = std::env::var("APPDATA") {
        let programs_dir = PathBuf::from(&appdata)
            .join("Microsoft")
            .join("Windows")
            .join("Start Menu")
            .join("Programs");
        for name in &names {
            let _ = std::fs::remove_file(programs_dir.join(name));
        }
    }
}

fn cleanup_data_dirs() {
    if let Ok(local) = std::env::var("LOCALAPPDATA") {
        let _ = std::fs::remove_dir_all(PathBuf::from(local).join("XbCode"));
    }
}

fn delete_all_except_self(dir: &Path, self_exe: &Path) -> (Vec<String>, String) {
    let self_key = normalize_path_text(&self_exe.to_string_lossy());
    let mut leftovers: Vec<String> = Vec::new();
    let mut last_err = String::new();
    for attempt in 0..12 {
        if attempt == 3 || attempt == 7 {
            kill_processes_in_dir(dir);
        }
        leftovers.clear();
        let mut remaining = 0usize;
        match std::fs::read_dir(dir) {
            Ok(rd) => {
                let entries: Vec<PathBuf> = rd.flatten().map(|e| e.path()).collect();
                for p in entries {
                    if normalize_path_text(&p.to_string_lossy()) == self_key {
                        continue;
                    }
                    let res = if p.is_dir() {
                        std::fs::remove_dir_all(&p)
                    } else {
                        std::fs::remove_file(&p)
                    };
                    if let Err(e) = res {
                        if p.exists() {
                            remaining += 1;
                            last_err = e.to_string();
                            if leftovers.len() < 20 {
                                leftovers.push(
                                    p.file_name()
                                        .map(|n| n.to_string_lossy().to_string())
                                        .unwrap_or_default(),
                                );
                            }
                        }
                    }
                }
            }
            Err(e) => {
                last_err = e.to_string();
                remaining = 1;
            }
        }
        if remaining == 0 {
            let mut rest = 0usize;
            if let Ok(rd) = std::fs::read_dir(dir) {
                for e in rd.flatten() {
                    if normalize_path_text(&e.path().to_string_lossy()) != self_key {
                        rest += 1;
                    }
                }
            }
            if rest == 0 {
                return (Vec::new(), String::new());
            }
        }
        std::thread::sleep(Duration::from_millis(350));
    }
    (leftovers, last_err)
}

fn sanitize_cmd_path(p: &Path) -> String {
    p.to_string_lossy().replace('"', "")
}

/// 校验待删除目录必须是卸载程序自身所在目录（安装目录），且不能是盘符根目录；
/// 确保卸载只删除 `xxx/xbcode` 自身，绝不向上删除父目录。
fn is_self_install_dir(dir: &Path, self_exe: &Path) -> bool {
    if dir.file_name().is_none() || dir.parent().is_none() {
        return false;
    }
    let dir_key = normalize_path_text(&dir.to_string_lossy());
    if dir_key.is_empty() {
        return false;
    }
    let parent_key = self_exe
        .parent()
        .map(|p| normalize_path_text(&p.to_string_lossy()))
        .unwrap_or_default();
    !parent_key.is_empty() && dir_key == parent_key
}

fn spawn_hidden_cmd(cmd: &str) {
    // 使用系统目录作为工作目录执行，避免当前工作目录位于待删除的安装目录内导致 rmdir 失败
    let work_dir = std::env::var("SystemRoot").unwrap_or_else(|_| "C:\\Windows".to_string());
    let _ = Command::new("cmd.exe")
        .current_dir(work_dir)
        .raw_arg(format!("/c {}", cmd))
        .creation_flags(CREATE_NO_WINDOW)
        .spawn();
}

fn schedule_temp_cleanup(temp: &Path) {
    let temp_s = sanitize_cmd_path(temp);
    // WebView2 进程退出后可能短暂占用缓存文件，延迟并多次重试删除临时目录
    let mut cmd = String::from("ping -n 3 127.0.0.1 >nul");
    for _ in 0..8 {
        cmd.push_str(&format!(
            " & rmdir /s /q \"{}\" 2>nul & ping -n 2 127.0.0.1 >nul",
            temp_s
        ));
    }
    spawn_hidden_cmd(&cmd);
}

fn schedule_final_cleanup(self_exe: &Path, dir: &Path, temp: &Path) {
    let self_s = sanitize_cmd_path(self_exe);
    let dir_s = sanitize_cmd_path(dir);
    let temp_s = sanitize_cmd_path(temp);
    let mut cmd = format!(
        "ping -n 3 127.0.0.1 >nul & reg delete \"HKCU\\Software\\Microsoft\\Windows\\CurrentVersion\\Run\" /v \"XbCodeDesktop\" /f >nul 2>nul & del /f /q \"{}\" 2>nul & ping -n 2 127.0.0.1 >nul",
        self_s
    );
    // 仅删除安装目录自身（如 D:/test-install/xbcode），不触碰其父目录（如 D:/test-install）
    if is_self_install_dir(dir, self_exe) {
        for _ in 0..4 {
            cmd.push_str(&format!(
                " & rmdir /s /q \"{}\" 2>nul & ping -n 2 127.0.0.1 >nul",
                dir_s
            ));
        }
    }
    for _ in 0..8 {
        cmd.push_str(&format!(
            " & rmdir /s /q \"{}\" 2>nul & ping -n 2 127.0.0.1 >nul",
            temp_s
        ));
    }
    spawn_hidden_cmd(&cmd);
}

// ---------------------------------------------------------------------------
// 卸载执行（后台线程，更新界面进度）
// ---------------------------------------------------------------------------

fn run_worker() {
    let dir_str = INSTALL_DIR.lock().map(|g| g.clone()).unwrap_or_default();
    let dir = PathBuf::from(&dir_str);
    let self_exe = exe_path();

    send_step("stop", "正在停止运行中的服务与启动器进程…");
    kill_processes_in_dir(&dir);

    send_step("clean", "正在清理快捷方式与本地浏览器数据…");
    let installed = dir.join("xbcode.exe").exists() || dir.join("launcher.exe").exists();
    if installed {
        remove_shortcuts();
        cleanup_data_dirs();
    }

    send_step("delete", "正在删除程序文件、配置与数据库…");
    let (leftovers, last_err) = delete_all_except_self(&dir, &self_exe);
    let display_dir = dir_str.replace('\\', "/");
    if leftovers.is_empty() && last_err.is_empty() {
        UI_STATE.store(STATE_DONE, Ordering::SeqCst);
        send_ui(format!(
            "{{\"event\":\"done\",\"ok\":true,\"dir\":\"{}\"}}",
            json_escape(&display_dir)
        ));
    } else {
        UI_STATE.store(STATE_FAILED, Ordering::SeqCst);
        let arr = leftovers
            .iter()
            .map(|s| format!("\"{}\"", json_escape(s)))
            .collect::<Vec<_>>()
            .join(",");
        let msg = if last_err.is_empty() {
            "部分文件未能删除，关闭此窗口后将自动重试清理残留文件。".to_string()
        } else {
            format!(
                "部分文件未能删除（{}），关闭此窗口后将自动重试清理。",
                last_err
            )
        };
        send_ui(format!(
            "{{\"event\":\"done\",\"ok\":false,\"message\":\"{}\",\"leftovers\":[{}],\"dir\":\"{}\"}}",
            json_escape(&msg),
            arr,
            json_escape(&display_dir)
        ));
    }
}

fn fallback_native(dir: &Path, self_exe: &Path, temp: &Path) {
    let app = app_display_name();
    let confirm_text = format!(
        "确定要卸载 {} 吗？\n\n卸载将停止正在运行的服务，并删除安装目录中的所有程序文件、配置与数据库，同时移除桌面和开始菜单快捷方式。\n\n此操作不可恢复，是否继续？",
        app
    );
    let text = wide(&confirm_text);
    let cap_text = format!("卸载 {}", app);
    let cap = wide(&cap_text);
    let r = unsafe {
        MessageBoxW(
            null_mut(),
            text.as_ptr(),
            cap.as_ptr(),
            MB_YESNO | MB_ICONQUESTION | MB_DEFBUTTON2 | MB_SETFOREGROUND,
        )
    };
    if r != IDYES {
        schedule_temp_cleanup(temp);
        return;
    }
    kill_processes_in_dir(dir);
    let installed = dir.join("xbcode.exe").exists() || dir.join("launcher.exe").exists();
    if installed {
        remove_shortcuts();
        cleanup_data_dirs();
    }
    let (leftovers, last_err) = delete_all_except_self(dir, self_exe);
    if leftovers.is_empty() && last_err.is_empty() {
        unsafe {
            let done_text = format!("卸载完成，{} 已从您的计算机中移除。", app_display_name());
            let cap_text = format!("卸载 {}", app_display_name());
            show_message_box(&done_text, &cap_text, MB_OK | MB_ICONINFORMATION);
        }
    } else {
        unsafe {
            let cap_text = format!("卸载 {}", app_display_name());
            show_message_box(
                "部分文件未能立即删除，关闭提示后将自动重试清理安装目录。",
                &cap_text,
                MB_OK | MB_ICONWARNING,
            );
        }
    }
    schedule_final_cleanup(self_exe, dir, temp);
}

fn finalize_and_exit(hwnd: HWND) {
    let dir = INSTALL_DIR.lock().map(|g| g.clone()).unwrap_or_default();
    let self_exe = exe_path();
    let temp = temp_ui_dir();
    schedule_final_cleanup(&self_exe, Path::new(&dir), &temp);
    unsafe {
        DestroyWindow(hwnd);
    }
}

fn handle_action(hwnd: HWND, action: &str) {
    match action {
        "cancel" => {
            if UI_STATE.load(Ordering::SeqCst) == STATE_CONFIRM {
                schedule_temp_cleanup(&temp_ui_dir());
                unsafe {
                    DestroyWindow(hwnd);
                }
            }
        }
        "confirm" => {
            if UI_STATE
                .compare_exchange(STATE_CONFIRM, STATE_RUNNING, Ordering::SeqCst, Ordering::SeqCst)
                .is_ok()
            {
                std::thread::spawn(run_worker);
            }
        }
        "finish" => {
            let st = UI_STATE.load(Ordering::SeqCst);
            if st == STATE_DONE || st == STATE_FAILED {
                finalize_and_exit(hwnd);
            }
        }
        _ => {}
    }
}

// ---------------------------------------------------------------------------
// 窗口与 WebView2
// ---------------------------------------------------------------------------

fn on_web_ready() {
    let html = UI_HTML.replace("{{APP_NAME}}", &app_display_name());
    unsafe {
        webview::navigate_to_string(&html);
    }
}

fn on_web_message(raw: &str) {
    let text = raw.trim();
    if text == "ready" {
        let dir = INSTALL_DIR.lock().map(|g| g.clone()).unwrap_or_default();
        let display_dir = dir.replace('\\', "/");
        send_ui(format!(
            "{{\"event\":\"init\",\"dir\":\"{}\"}}",
            json_escape(&display_dir)
        ));
    } else if text == "confirm" || text == "cancel" || text == "finish" {
        send_ui(format!("@@ACTION@@{}", text));
    }
}

extern "system" fn wndproc(hwnd: HWND, msg: u32, wp: WPARAM, lp: LPARAM) -> LRESULT {
    if let Some(r) = unsafe { chrome_on_message(hwnd, msg, wp, lp) } {
        return r;
    }
    match msg {
        WM_SIZE => {
            unsafe {
                webview::resize(hwnd);
            }
            0
        }
        WM_CLOSE => {
            let st = UI_STATE.load(Ordering::SeqCst);
            if st == STATE_RUNNING {
                return 0;
            }
            if st == STATE_DONE || st == STATE_FAILED {
                finalize_and_exit(hwnd);
            } else {
                schedule_temp_cleanup(&temp_ui_dir());
                unsafe {
                    DestroyWindow(hwnd);
                }
            }
            0
        }
        WM_UI_EVENT => {
            let pending: Vec<String> = {
                let mut q = UI_QUEUE.lock().unwrap();
                q.drain(..).collect()
            };
            for item in pending {
                if let Some(action) = item.strip_prefix("@@ACTION@@") {
                    handle_action(hwnd, action);
                } else {
                    unsafe {
                        webview::post_json(&item);
                    }
                }
            }
            0
        }
        WM_DESTROY => {
            HWND_STATE.store(0, Ordering::SeqCst);
            unsafe {
                PostQuitMessage(0);
            }
            0
        }
        _ => unsafe { DefWindowProcW(hwnd, msg, wp, lp) },
    }
}

fn ensure_loader(temp: &Path) -> Result<String, String> {
    let dll = temp.join("WebView2Loader.dll");
    let same = std::fs::metadata(&dll)
        .map(|m| m.len() as usize == LOADER_DLL.len())
        .unwrap_or(false);
    if !same {
        std::fs::create_dir_all(temp).map_err(|e| format!("创建临时目录失败：{}", e))?;
        std::fs::write(&dll, LOADER_DLL).map_err(|e| format!("释放 WebView2Loader.dll 失败：{}", e))?;
    }
    Ok(dll.to_string_lossy().to_string())
}

/// 从 config.json 中读取字符串字段（兼容无空格写法）
fn config_str(raw: &str, key: &str) -> Option<String> {
    let pat = format!("\"{}\":", key);
    let idx = raw.find(&pat)?;
    let rest = raw[idx + pat.len()..].trim_start();
    if !rest.starts_with('"') {
        return None;
    }
    let chars: Vec<char> = rest[1..].chars().collect();
    let mut out = String::new();
    let mut i = 0;
    while i < chars.len() {
        let c = chars[i];
        if c == '"' {
            return Some(out);
        }
        if c == '\\' {
            i += 1;
            if i >= chars.len() {
                break;
            }
            match chars[i] {
                '"' => out.push('"'),
                '\\' => out.push('\\'),
                '/' => out.push('/'),
                'n' => out.push('\n'),
                'r' => out.push('\r'),
                't' => out.push('\t'),
                'u' => {
                    if i + 4 < chars.len() {
                        let hex: String = chars[i + 1..i + 5].iter().collect();
                        if let Ok(code) = u32::from_str_radix(&hex, 16) {
                            if let Some(ch) = char::from_u32(code) {
                                out.push(ch);
                            }
                        }
                        i += 4;
                    }
                }
                other => out.push(other),
            }
        } else {
            out.push(c);
        }
        i += 1;
    }
    None
}

fn main() {
    unsafe {
        SetProcessDPIAware();
        CoInitializeEx(null_mut(), 2);
    }
    debug_log("[uninstaller] start");

    let self_exe = exe_path();
    let install_dir = match self_exe.parent() {
        Some(p) if !p.as_os_str().is_empty() => p.to_path_buf(),
        _ => {
            unsafe {
                show_message_box(
                    "无法确定安装目录，卸载中止。",
                    "卸载程序",
                    MB_OK | MB_ICONWARNING,
                );
            }
            return;
        }
    };
    if let Ok(mut guard) = INSTALL_DIR.lock() {
        *guard = install_dir.to_string_lossy().to_string();
    }
    // 应用名称与版本号：从统一配置 config.json 读取
    let cfg_raw = std::fs::read_to_string(install_dir.join("config.json")).unwrap_or_default();
    let app_name = config_str(&cfg_raw, "app_name")
        .map(|s| s.trim().to_string())
        .unwrap_or_default();
    let app_display = if app_name.is_empty() { "xbCode".to_string() } else { app_name };
    if let Ok(mut guard) = APP_NAME.lock() {
        *guard = app_display.clone();
    }
    // 清理安装记录（按应用包名标识），避免卸载后再次运行安装包被误判为已安装
    let package_name = config_str(&cfg_raw, "package_name")
        .map(|s| s.trim().to_lowercase())
        .unwrap_or_default();
    let identity = if package_name.is_empty() { app_display.clone() } else { package_name };
    if let Ok(local) = std::env::var("LOCALAPPDATA") {
        let key: String = identity
            .as_bytes()
            .iter()
            .map(|b| format!("{:02x}", b))
            .collect();
        let key = if key.is_empty() { "default".to_string() } else { key };
        let _ = std::fs::remove_file(
            PathBuf::from(local)
                .join("XbCodeSetup")
                .join("installs")
                .join(format!("{}.json", key)),
        );
    }
    let app_version = config_str(&cfg_raw, "app_version")
        .map(|s| s.trim().to_string())
        .unwrap_or_default();
    if let Ok(mut guard) = APP_VERSION.lock() {
        *guard = app_version;
    }

    let temp = temp_ui_dir();
    let loader = match ensure_loader(&temp) {
        Ok(v) => v,
        Err(e) => {
            debug_log(&format!("[uninstaller] loader failed: {}", e));
            fallback_native(&install_dir, &self_exe, &temp);
            return;
        }
    };
    let user_data = temp.join("webview");

    let spec = WindowSpec {
        class_name: "XbCodeUninstallWindow".to_string(),
        title: app_display_title(),
        width: 560,
        height: 486,
        style: WS_POPUP | WS_SYSMENU | WS_MINIMIZEBOX,
        ex_style: WS_EX_APPWINDOW,
        resizable: false,
        custom_chrome: true,
    };
    let hwnd = unsafe { create_centered_window(&spec, wndproc) };
    if hwnd.is_null() {
        fallback_native(&install_dir, &self_exe, &temp);
        return;
    }
    HWND_STATE.store(hwnd as usize, Ordering::SeqCst);
    unsafe {
        ShowWindow(hwnd, SW_SHOW);
        UpdateWindow(hwnd);
    }
    webview::set_content_insets(0, TITLEBAR_HEIGHT, 0, 0);

    let config = webview::WebViewConfig {
        menu_enabled: false,
        external_links: false,
        on_ready: on_web_ready,
        on_message: on_web_message,
        on_nav_done: None,
    };
    let ud_s = user_data.to_string_lossy().to_string();
    if let Err(e) = webview::init(hwnd, &loader, &ud_s, config) {
        debug_log(&format!("[uninstaller] webview init failed: {}", e));
        unsafe {
            DestroyWindow(hwnd);
        }
        fallback_native(&install_dir, &self_exe, &temp);
        return;
    }
    unsafe {
        message_loop();
        webview::close();
    }
    debug_log("[uninstaller] exit");
}
