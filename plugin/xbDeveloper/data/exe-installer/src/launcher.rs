// xbCode 桌面启动器（Rust + WebView2）
// 启动本地服务、以内置浏览器打开 /backend 管理后台、关闭窗口最小化到系统托盘
#![windows_subsystem = "windows"]
#![allow(non_snake_case, non_camel_case_types, dead_code)]

mod webview;
mod win;

use std::collections::VecDeque;
use std::fs::File;
use std::io::{Read, Seek, SeekFrom};
use std::path::{Path, PathBuf};
use std::ptr::{null, null_mut};
use std::sync::atomic::{AtomicBool, AtomicUsize, Ordering};
use std::sync::Mutex;

use win::*;

const SPLASH_HTML: &str = include_str!("ui/launcher.html");
const WM_TRAY: u32 = WM_APP + 2;
const WM_UI_EVENT: u32 = WM_APP + 1;
const TRAY_ID: u32 = 1;
const CMD_OPEN: usize = 1;
const CMD_EXIT: usize = 2;
const LINK_MAGIC: &[u8; 8] = b"XBLINK01";

static HWND_STATE: AtomicUsize = AtomicUsize::new(0);
static TRAY_ADDED: AtomicBool = AtomicBool::new(false);
static CHILD_PID: AtomicUsize = AtomicUsize::new(0);
static SERVICE_STARTED: AtomicBool = AtomicBool::new(false);
static UI_QUEUE: Mutex<VecDeque<String>> = Mutex::new(VecDeque::new());
static LINK_MODE: AtomicBool = AtomicBool::new(false);
static SHOWING_ERROR: AtomicBool = AtomicBool::new(false);
static LINK_URL: Mutex<String> = Mutex::new(String::new());
static LINK_TITLE: Mutex<String> = Mutex::new(String::new());
static LINK_VERSION: Mutex<String> = Mutex::new(String::new());
static LOCAL_APP_NAME: Mutex<String> = Mutex::new(String::new());
static LOCAL_APP_VERSION: Mutex<String> = Mutex::new(String::new());
static AUTO_LOGIN: Mutex<Option<(String, String)>> = Mutex::new(None);
static AUTO_LOGIN_DIR: Mutex<PathBuf> = Mutex::new(PathBuf::new());
static PENDING_SETTINGS: AtomicBool = AtomicBool::new(false);
static AUTO_LOGIN_ENABLED: AtomicBool = AtomicBool::new(true);
static NOTIFY_WINDOWS: AtomicBool = AtomicBool::new(false);
static THEME_HEX: Mutex<String> = Mutex::new(String::new());

// 在线更新相关状态
static UPDATE_BASE_URL: Mutex<String> = Mutex::new(String::new());
// 打包时固化的版权信息（组织名称 / 组织链接）
static ABOUT_NAME_EMBED: Mutex<String> = Mutex::new(String::new());
static ABOUT_URL_EMBED: Mutex<String> = Mutex::new(String::new());
static AUTO_UPDATE_ENABLED: AtomicBool = AtomicBool::new(true);
static UPDATE_INTERVAL_MINUTES: AtomicUsize = AtomicUsize::new(10);
static NAV_REAL_STARTED: AtomicBool = AtomicBool::new(false);
static UPDATE_CHECKED: AtomicBool = AtomicBool::new(false);
static UPDATE_DOWNLOADING: AtomicBool = AtomicBool::new(false);

#[derive(Clone)]
struct UpdateInfo {
    version_name: String,
    content: String,
    force_update: bool,
    download_url: String,
}

static PENDING_UPDATE: Mutex<Option<UpdateInfo>> = Mutex::new(None);

// 最小化到托盘 / 从托盘唤起的动画参数
const ANIM_TIMER_ID: usize = 0xA11;
const ANIM_MS: u32 = 220;
const ANIM_DX: i32 = 48;
const ANIM_DY: i32 = 56;

#[derive(Clone, Copy)]
struct WindowAnim {
    showing: bool,
    start_ms: u32,
    base: RECT,
    placement: WINDOWPLACEMENT,
}

static WINDOW_ANIM: Mutex<Option<WindowAnim>> = Mutex::new(None);
static LAST_WAS_MAXIMIZED: AtomicBool = AtomicBool::new(false);

/// 安装目录统一配置文件模型（app-name / app-version / auto-login / desktop-settings / update-base 等 txt 合并为 config.json）
#[derive(Clone)]
struct AppConfig {
    app_name: String,
    package_name: String,
    app_version: String,
    update_base_url: String,
    about_name: String,
    about_url: String,
    auto_login_user: String,
    auto_login_pass: String,
    autologin: bool,
    notify_windows: bool,
    autoupdate: bool,
    update_interval: u32,
    theme: String,
}

impl Default for AppConfig {
    fn default() -> Self {
        Self {
            app_name: String::new(),
            package_name: String::new(),
            app_version: String::new(),
            update_base_url: String::new(),
            about_name: String::new(),
            about_url: String::new(),
            auto_login_user: String::new(),
            auto_login_pass: String::new(),
            autologin: true,
            // Windows 系统通知默认开启（与软件内通知并行）
            notify_windows: true,
            autoupdate: true,
            update_interval: 10,
            theme: "#0f6ad6".to_string(),
        }
    }
}

static APP_CONFIG: Mutex<Option<AppConfig>> = Mutex::new(None);

fn config_file(dir: &Path) -> PathBuf {
    dir.join("config.json")
}

fn json_escape(s: &str) -> String {
    let mut out = String::with_capacity(s.len());
    for c in s.chars() {
        match c {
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

/// 记录当前应用已安装目录，供安装包再次运行时按应用包名检测并进入更新界面
fn register_install_record(dir: &Path, name: &str, package_name: &str, version: &str) {
    let name = if name.trim().is_empty() { "xbCode" } else { name.trim() };
    let package_name = package_name.trim().to_lowercase();
    let identity = if package_name.is_empty() {
        name.to_string()
    } else {
        package_name.clone()
    };
    let key: String = identity
        .as_bytes()
        .iter()
        .map(|b| format!("{:02x}", b))
        .collect();
    let key = if key.is_empty() { "default".to_string() } else { key };
    let base = std::env::var("LOCALAPPDATA")
        .map(PathBuf::from)
        .unwrap_or_else(|_| std::env::temp_dir())
        .join("XbCodeSetup")
        .join("installs");
    let _ = create_dir_all(&base);
    let dir_text = dir.to_string_lossy().replace('\\', "/");
    let content = format!(
        "{{\"dir\":\"{}\",\"name\":\"{}\",\"package_name\":\"{}\",\"version\":\"{}\"}}",
        json_escape(&dir_text),
        json_escape(name),
        json_escape(&package_name),
        json_escape(version.trim())
    );
    let _ = std::fs::write(base.join(format!("{}.json", key)), content);
}

fn config_snapshot() -> AppConfig {
    APP_CONFIG
        .lock()
        .ok()
        .and_then(|g| g.clone())
        .unwrap_or_default()
}

fn parse_hex_color(v: &str) -> Option<(u32, u32, u32)> {
    let s = v.trim().trim_start_matches('#');
    if s.len() != 6 || !s.chars().all(|c| c.is_ascii_hexdigit()) {
        return None;
    }
    let n = u32::from_str_radix(s, 16).ok()?;
    Some(((n >> 16) & 255, (n >> 8) & 255, n & 255))
}

fn current_theme_hex() -> String {
    let v = THEME_HEX.lock().map(|g| g.clone()).unwrap_or_default();
    if parse_hex_color(&v).is_some() {
        v.to_lowercase()
    } else {
        "#0f6ad6".to_string()
    }
}

/// 读取安装目录统一配置 config.json
fn read_app_config(dir: &Path) -> AppConfig {
    let mut cfg = AppConfig::default();
    if let Some(raw) = read_text_file(&config_file(dir)) {
        if let Some(v) = json_take_string(&raw, "app_name") {
            cfg.app_name = v;
        }
        if let Some(v) = json_take_string(&raw, "package_name") {
            cfg.package_name = v.trim().to_lowercase();
        }
        if let Some(v) = json_take_string(&raw, "app_version") {
            cfg.app_version = v;
        }
        if let Some(v) = json_take_string(&raw, "update_base_url") {
            cfg.update_base_url = v;
        }
        if let Some(v) = json_take_string(&raw, "about_name") {
            cfg.about_name = v;
        }
        if let Some(v) = json_take_string(&raw, "about_url") {
            cfg.about_url = v;
        }
        if let Some(v) = json_take_string(&raw, "username") {
            // 账号密码在 config.json 中以密文保存，读取时解密（兼容旧版明文）
            cfg.auto_login_user = win::decrypt_secret(v.trim());
        }
        if let Some(v) = json_take_string(&raw, "password") {
            cfg.auto_login_pass = win::decrypt_secret(&v);
        }
        if let Some(v) = json_take_bool(&raw, "autologin") {
            cfg.autologin = v;
        }
        if let Some(v) = json_take_bool(&raw, "notify_windows") {
            cfg.notify_windows = v;
        } else if let Some(v) = json_take_string(&raw, "notify") {
            // 兼容旧版 config.json 的 notify 字符串字段
            cfg.notify_windows = v == "windows";
        }
        if let Some(v) = json_take_bool(&raw, "autoupdate") {
            cfg.autoupdate = v;
        }
        if let Some(v) = json_take_u32(&raw, "update_interval") {
            cfg.update_interval = normalize_update_interval(v);
        }
        if let Some(v) = json_take_string(&raw, "theme") {
            let t = v.trim();
            if parse_hex_color(t).is_some() {
                cfg.theme = t.to_lowercase();
            }
        }
    }
    cfg
}

/// 写入统一配置文件 config.json
fn write_app_config(dir: &Path, cfg: &AppConfig) {
    if dir.as_os_str().is_empty() {
        return;
    }
    // 账号密码加密后再落盘，禁止以明文写入 config.json
    let enc_user = win::encrypt_secret(cfg.auto_login_user.trim());
    let enc_pass = win::encrypt_secret(&cfg.auto_login_pass);
    let content = format!(
        "{{\n  \"app_name\":{},\n  \"package_name\":{},\n  \"app_version\":{},\n  \"update_base_url\":{},\n  \"about_name\":{},\n  \"about_url\":{},\n  \"auto_login\":{{\n    \"username\":{},\n    \"password\":{}\n  }},\n  \"desktop_settings\":{{\n    \"autologin\":{},\n    \"notify_windows\":{},\n    \"autoupdate\":{},\n    \"update_interval\":{},\n    \"theme\":{}\n  }}\n}}\n",
        js_string(cfg.app_name.trim()),
        js_string(cfg.package_name.trim()),
        js_string(cfg.app_version.trim()),
        js_string(cfg.update_base_url.trim()),
        js_string(cfg.about_name.trim()),
        js_string(cfg.about_url.trim()),
        js_string(&enc_user),
        js_string(&enc_pass),
        if cfg.autologin { "true" } else { "false" },
        if cfg.notify_windows { "true" } else { "false" },
        if cfg.autoupdate { "true" } else { "false" },
        cfg.update_interval,
        js_string(cfg.theme.trim())
    );
    let _ = std::fs::write(config_file(dir), content);
}

fn persist_config(cfg: AppConfig) {
    if let Ok(mut g) = APP_CONFIG.lock() {
        *g = Some(cfg.clone());
    }
    let dir = AUTO_LOGIN_DIR.lock().map(|g| g.clone()).unwrap_or_default();
    write_app_config(&dir, &cfg);
}

/// 将当前桌面设置（自动登录开关 / 通知方式 / 自动更新 / 主题色）写回统一配置
fn save_desktop_settings(_dir: &Path) {
    let mut cfg = config_snapshot();
    cfg.autologin = AUTO_LOGIN_ENABLED.load(Ordering::SeqCst);
    cfg.notify_windows = NOTIFY_WINDOWS.load(Ordering::SeqCst);
    cfg.autoupdate = AUTO_UPDATE_ENABLED.load(Ordering::SeqCst);
    cfg.update_interval = UPDATE_INTERVAL_MINUTES.load(Ordering::SeqCst) as u32;
    cfg.theme = current_theme_hex();
    persist_config(cfg);
}

/// 更新检查间隔仅接受预设档位（分钟），非法值回退 24 小时
fn normalize_update_interval(v: u32) -> u32 {
    match v {
        1 | 10 | 30 | 60 | 360 | 720 | 1440 | 10080 => v,
        _ => 10,
    }
}

fn json_take_u32(json: &str, key: &str) -> Option<u32> {
    let pat = format!("\"{}\":", key);
    let idx = json.find(&pat)?;
    let rest = json[idx + pat.len()..].trim_start();
    let digits: String = rest.chars().take_while(|c| c.is_ascii_digit()).collect();
    digits.parse::<u32>().ok()
}

fn is_autostart_enabled() -> bool {
    use std::os::windows::process::CommandExt;
    std::process::Command::new("reg")
        .args([
            "query",
            r"HKCU\Software\Microsoft\Windows\CurrentVersion\Run",
            "/v",
            "XbCodeDesktop",
        ])
        .creation_flags(0x08000000)
        .output()
        .map(|o| o.status.success())
        .unwrap_or(false)
}

fn set_autostart_enabled(enable: bool) {
    use std::os::windows::process::CommandExt;
    if enable {
        let exe = exe_path().to_string_lossy().replace('/', "\\");
        let val = format!("\"{}\"", exe);
        let _ = std::process::Command::new("reg")
            .args([
                "add",
                r"HKCU\Software\Microsoft\Windows\CurrentVersion\Run",
                "/v",
                "XbCodeDesktop",
                "/t",
                "REG_SZ",
                "/d",
                &val,
                "/f",
            ])
            .creation_flags(0x08000000)
            .output();
    } else {
        let _ = std::process::Command::new("reg")
            .args([
                "delete",
                r"HKCU\Software\Microsoft\Windows\CurrentVersion\Run",
                "/v",
                "XbCodeDesktop",
                "/f",
            ])
            .creation_flags(0x08000000)
            .output();
    }
}

/// 托盘图标 / Windows 系统气泡通知（用于待办事项提醒）
fn show_system_notification(title: &str, body: &str) {
    let hwnd = HWND_STATE.load(Ordering::SeqCst) as HWND;
    if hwnd.is_null() {
        return;
    }
    let mut data: NOTIFYICONDATAW = unsafe { std::mem::zeroed() };
    data.cbSize = std::mem::size_of::<NOTIFYICONDATAW>() as u32;
    data.hWnd = hwnd;
    data.uID = TRAY_ID;
    data.uFlags = NIF_INFO;
    data.dwInfoFlags = NIIF_INFO;
    fill_wide(&mut data.szInfoTitle, title);
    fill_wide(&mut data.szInfo, body);
    unsafe {
        Shell_NotifyIconW(NIM_MODIFY, &data);
    }
}

fn fill_wide(dst: &mut [u16], text: &str) {
    if dst.is_empty() {
        return;
    }
    let mut i = 0usize;
    for ch in text.chars() {
        if i + 1 >= dst.len() {
            break;
        }
        let mut buf = [0u16; 2];
        let enc = ch.encode_utf16(&mut buf);
        if i + enc.len() >= dst.len() {
            break;
        }
        for &u in enc.iter() {
            dst[i] = u;
            i += 1;
        }
    }
    dst[i] = 0;
}

fn on_settings_save(raw: &str) {
    let mut map: std::collections::HashMap<&str, &str> = std::collections::HashMap::new();
    for line in raw.lines().skip(1) {
        let line = line.trim_end_matches('\r');
        if let Some((k, v)) = line.split_once('=') {
            map.insert(k.trim(), v);
        }
    }
    let auto_on = map.get("autologin").copied() == Some("1");
    let user = map.get("user").copied().unwrap_or("").trim().to_string();
    let pass = map.get("pass").copied().unwrap_or("").trim_end_matches('\r').to_string();
    if auto_on && user.is_empty() {
        return;
    }
    let enabled = auto_on && !user.is_empty();
    AUTO_LOGIN_ENABLED.store(enabled, Ordering::SeqCst);
    if !user.is_empty() || !pass.is_empty() {
        save_auto_login(&user, &pass);
    } else if !enabled {
        save_auto_login("", "");
    }
    set_autostart_enabled(map.get("autostart").copied() == Some("1"));
    // 软件内通知始终开启；notifywin 控制是否同时发送 Windows 系统通知
    let notify_win = map
        .get("notifywin")
        .copied()
        .map(|v| v == "1")
        .or_else(|| map.get("notify").copied().map(|v| v == "windows"))
        .unwrap_or_else(|| NOTIFY_WINDOWS.load(Ordering::SeqCst));
    NOTIFY_WINDOWS.store(notify_win, Ordering::SeqCst);
    // 未配置在线更新地址时强制关闭自动更新（开关在界面中也不可用）
    let has_update_base = !update_base_url().is_empty();
    let prev_auto_update = AUTO_UPDATE_ENABLED.load(Ordering::SeqCst);
    let want_auto_update = map.get("autoupdate").copied().map(|v| v == "1").unwrap_or(prev_auto_update);
    AUTO_UPDATE_ENABLED.store(has_update_base && want_auto_update, Ordering::SeqCst);
    if let Some(v) = map
        .get("interval")
        .copied()
        .and_then(|s| s.trim().parse::<u32>().ok())
    {
        UPDATE_INTERVAL_MINUTES.store(normalize_update_interval(v) as usize, Ordering::SeqCst);
    }
    if let Some(theme) = map.get("theme").map(|s| s.trim().to_lowercase()) {
        if parse_hex_color(&theme).is_some() {
            if let Ok(mut g) = THEME_HEX.lock() {
                *g = theme;
            }
        }
    }
    let dir = AUTO_LOGIN_DIR.lock().map(|g| g.clone()).unwrap_or_default();
    save_desktop_settings(&dir);
    if let Some((r, g, b)) = parse_hex_color(&current_theme_hex()) {
        win::set_theme_color(r, g, b);
        let hwnd = HWND_STATE.load(Ordering::SeqCst) as HWND;
        if !hwnd.is_null() {
            unsafe {
                InvalidateRect(hwnd, std::ptr::null(), 0);
            }
        }
    }
    unsafe {
        webview::execute_script(&format!(
            "window.__xbNotifyWindows={};",
            if notify_win { "true" } else { "false" }
        ));
    }
    if enabled {
        try_auto_login();
    }
    // 由关闭切换为开启自动更新时，立即检查一次
    if AUTO_UPDATE_ENABLED.load(Ordering::SeqCst) && !prev_auto_update {
        maybe_auto_check_update(true);
    }
}

fn update_base_url() -> String {
    UPDATE_BASE_URL
        .lock()
        .map(|g| g.trim().trim_end_matches('/').to_string())
        .unwrap_or_default()
}

/// 注入系统版本 / 在线更新交互桥接脚本（更新提示弹窗与进度更新）
fn inject_update_bridge() {
    if !webview::is_ready() {
        return;
    }
    let theme = current_theme_hex();
    let js = UPDATE_BRIDGE_JS.replace(
        "__UPDATE_HTML__",
        &js_string(&UPDATE_HTML.replace("__THEME__", &theme)),
    );
    unsafe {
        webview::execute_script(&js);
    }
}

/// 在页面脚本上下文执行一段 JS（通过 UI 事件队列回到 UI 线程执行）
fn post_js(js: String) {
    send_ui(format!("@@JS@@{}", js));
}

fn post_update_progress_ex(text: &str, percent: Option<u32>, done: bool, error: bool) {
    let pct = match percent {
        Some(v) => v.min(100).to_string(),
        None => "null".to_string(),
    };
    post_js(format!(
        "window.__xbUpdateProgress&&window.__xbUpdateProgress({{text:{},percent:{},done:{},error:{}}});",
        js_string(text),
        pct,
        if done { "true" } else { "false" },
        if error { "true" } else { "false" }
    ));
}

fn post_update_progress(text: &str, done: bool, error: bool) {
    post_update_progress_ex(text, None, done, error);
}

fn find_curl() -> String {
    let sys = PathBuf::from(r"C:\Windows\System32\curl.exe");
    if sys.is_file() {
        return sys.to_string_lossy().to_string();
    }
    "curl".to_string()
}

/// 获取下载文件总字节数（拿不到时返回 0，进度条退化为不确定进度动画）
fn fetch_download_total(curl: &str, url: &str) -> u64 {
    let args = vec![
        "-fsSIL".to_string(),
        "--connect-timeout".to_string(),
        "15".to_string(),
        "--max-time".to_string(),
        "20".to_string(),
        url.to_string(),
    ];
    let mut total = 0u64;
    let _ = win::run_process_capture(curl, &args, "", &mut |line| {
        let lower = line.trim().to_lowercase();
        if let Some(rest) = lower.strip_prefix("content-length:") {
            if let Ok(v) = rest.trim().parse::<u64>() {
                if v > 0 {
                    total = v;
                }
            }
        }
    });
    total
}

/// 仅保留版本号中的数字与点，避免拼接 URL 时出现非法字符
fn sanitize_ver_for_url(v: &str) -> String {
    v.trim()
        .trim_start_matches(['v', 'V'])
        .chars()
        .filter(|c| c.is_ascii_alphanumeric() || *c == '.' || *c == '-' || *c == '_')
        .collect()
}

/// 当前应用包名（更新检测按包名匹配 xbAppVersion 记录，缺失时留空兼容旧安装）
fn app_package_name() -> String {
    config_snapshot().package_name.trim().to_lowercase()
}

/// URL 查询参数编码（避免包名中的特殊字符破坏请求地址）
fn url_encode_component(v: &str) -> String {
    let mut out = String::with_capacity(v.len());
    for b in v.as_bytes() {
        match *b {
            b'A'..=b'Z' | b'a'..=b'z' | b'0'..=b'9' | b'-' | b'_' | b'.' | b'~' => {
                out.push(*b as char);
            }
            _ => out.push_str(&format!("%{:02X}", b)),
        }
    }
    out
}

fn json_take_string(json: &str, key: &str) -> Option<String> {
    let pat = format!("\"{}\":", key);
    let idx = json.find(&pat)?;
    let rest = json[idx + pat.len()..].trim_start();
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
                'b' => out.push('\u{8}'),
                'f' => out.push('\u{c}'),
                'u' => {
                    if i + 4 < chars.len() {
                        let hex: String = chars[i + 1..i + 5].iter().collect();
                        if let Ok(code) = u32::from_str_radix(&hex, 16) {
                            // 处理 UTF-16 代理对
                            if (0xD800..=0xDBFF).contains(&code) && i + 10 < chars.len() && chars[i + 5] == '\\' && chars[i + 6] == 'u' {
                                let hex2: String = chars[i + 7..i + 11].iter().collect();
                                if let Ok(low) = u32::from_str_radix(&hex2, 16) {
                                    if (0xDC00..=0xDFFF).contains(&low) {
                                        let cp = 0x10000 + ((code - 0xD800) << 10) + (low - 0xDC00);
                                        if let Some(ch) = char::from_u32(cp) {
                                            out.push(ch);
                                        }
                                        i += 10;
                                        i += 1;
                                        continue;
                                    }
                                }
                            }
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

fn json_take_bool(json: &str, key: &str) -> Option<bool> {
    let pat = format!("\"{}\":", key);
    let idx = json.find(&pat)?;
    let rest = json[idx + pat.len()..].trim_start();
    if rest.starts_with("true") {
        Some(true)
    } else if rest.starts_with("false") {
        Some(false)
    } else {
        None
    }
}

fn parse_update_response(body: &str) -> Result<Option<UpdateInfo>, String> {
    if body.trim().is_empty() {
        return Err("更新服务返回内容为空".to_string());
    }
    match json_take_bool(body, "has_update") {
        Some(false) => Ok(None),
        Some(true) => {
            let version_name = json_take_string(body, "version_name").unwrap_or_default();
            if version_name.trim().is_empty() {
                return Err("更新信息缺少版本号".to_string());
            }
            let download_url = json_take_string(body, "download_url").unwrap_or_default();
            if download_url.trim().is_empty() {
                return Err("更新信息缺少下载地址".to_string());
            }
            Ok(Some(UpdateInfo {
                version_name: version_name.trim().to_string(),
                content: json_take_string(body, "content").unwrap_or_default(),
                force_update: json_take_bool(body, "force_update").unwrap_or(false),
                download_url: download_url.trim().to_string(),
            }))
        }
        None => {
            let msg = json_take_string(body, "msg").unwrap_or_default();
            if msg.trim().is_empty() {
                Err("更新服务返回数据格式异常".to_string())
            } else {
                Err(format!("检查更新失败：{}", msg.trim()))
            }
        }
    }
}

fn update_info_json(info: &UpdateInfo) -> String {
    format!(
        "{{\"has_update\":true,\"version_name\":{},\"content\":{},\"force_update\":{},\"download_url\":{}}}",
        js_string(&info.version_name),
        js_string(&info.content),
        if info.force_update { "true" } else { "false" },
        js_string(&info.download_url)
    )
}

/// 请求 xbAppVersion 插件检测更新（阻塞，需在后台线程调用）
fn check_update_remote(manual: bool) {
    let base = update_base_url();
    if base.is_empty() {
        if manual {
            post_js("window.__xbOnUpdateCheck&&window.__xbOnUpdateCheck({error:'未配置在线更新地址，请在打包构建时填写在线更新 BASE_URL 地址'});".to_string());
        }
        return;
    }
    let version = app_version();
    let ver = sanitize_ver_for_url(&version);
    let package_name = app_package_name();
    let mut url = format!(
        "{}/app/xbAppVersion/api/AppVersion/checkUpdate?device_type=pc&version_name={}",
        base, ver
    );
    if !package_name.is_empty() {
        url.push_str(&format!("&package_name={}", url_encode_component(&package_name)));
    }
    // PC 端固定按无root（10）查询，与 xb_app_version.root_mode 口径一致
    url.push_str("&root_mode=10");
    let curl = find_curl();
    let args = vec![
        "-fsSL".to_string(),
        "--connect-timeout".to_string(),
        "8".to_string(),
        "--max-time".to_string(),
        "20".to_string(),
        url,
    ];
    let mut body = String::new();
    let res = win::run_process_capture(&curl, &args, "", &mut |line| {
        if body.len() < 128 * 1024 {
            if !body.is_empty() {
                body.push('\n');
            }
            body.push_str(line);
        }
    });
    let result = match res {
        Ok(0) => parse_update_response(&body),
        Ok(_) => Err("检查更新失败，请检查网络连接或更新服务地址".to_string()),
        Err(_) => Err("检查更新失败，无法启动网络请求组件".to_string()),
    };
    match result {
        Ok(Some(info)) => {
            if let Ok(mut g) = PENDING_UPDATE.lock() {
                *g = Some(info.clone());
            }
            let json = update_info_json(&info);
            if manual {
                post_js(format!(
                    "window.__xbOnUpdateCheck&&window.__xbOnUpdateCheck({});",
                    json
                ));
            } else {
                post_js(format!(
                    "window.__xbShowUpdatePrompt&&window.__xbShowUpdatePrompt({});",
                    json
                ));
            }
        }
        Ok(None) => {
            if let Ok(mut g) = PENDING_UPDATE.lock() {
                *g = None;
            }
            if manual {
                post_js("window.__xbOnUpdateCheck&&window.__xbOnUpdateCheck({has_update:false});".to_string());
            }
        }
        Err(e) => {
            if manual {
                post_js(format!(
                    "window.__xbOnUpdateCheck&&window.__xbOnUpdateCheck({{error:{}}});",
                    js_string(&e)
                ));
            }
        }
    }
}

/// 启动时自动检查更新
fn maybe_auto_check_update(force: bool) {
    if !force && UPDATE_CHECKED.swap(true, Ordering::SeqCst) {
        return;
    }
    if !force && !AUTO_UPDATE_ENABLED.load(Ordering::SeqCst) {
        return;
    }
    if update_base_url().is_empty() {
        return;
    }
    UPDATE_CHECKED.store(true, Ordering::SeqCst);
    let delay = if force { 200 } else { 1500 };
    std::thread::spawn(move || {
        std::thread::sleep(std::time::Duration::from_millis(delay));
        check_update_remote(false);
    });
}

/// 后台定时检查更新：按「系统版本 → 自动检查更新间隔」循环，用户可在设置中随时调整
fn start_update_loop() {
    std::thread::spawn(|| {
        let mut last_check = std::time::Instant::now();
        loop {
            std::thread::sleep(std::time::Duration::from_secs(5));
            if !AUTO_UPDATE_ENABLED.load(Ordering::SeqCst) || update_base_url().is_empty() {
                last_check = std::time::Instant::now();
                continue;
            }
            let interval_secs =
                UPDATE_INTERVAL_MINUTES.load(Ordering::SeqCst).max(1) as u64 * 60;
            if last_check.elapsed().as_secs() < interval_secs {
                continue;
            }
            if UPDATE_DOWNLOADING.load(Ordering::SeqCst) {
                continue;
            }
            last_check = std::time::Instant::now();
            check_update_remote(false);
        }
    });
}

/// 下载新版本安装包并自动安装更新（后台线程）
fn start_download_update() {
    if UPDATE_DOWNLOADING.swap(true, Ordering::SeqCst) {
        return;
    }
    let info = PENDING_UPDATE.lock().ok().and_then(|g| g.clone());
    let info = match info {
        Some(i) => i,
        None => {
            UPDATE_DOWNLOADING.store(false, Ordering::SeqCst);
            post_update_progress("没有可下载的更新信息，请重新检查更新", true, true);
            return;
        }
    };
    std::thread::spawn(move || {
        use std::os::windows::process::CommandExt;
        use std::process::Stdio;

        let dir = exe_dir();
        let updates_dir = dir.join("runtime").join("updates");
        let _ = create_dir_all(&updates_dir);
        let raw_name = info
            .download_url
            .split('?')
            .next()
            .unwrap_or("")
            .rsplit('/')
            .next()
            .unwrap_or("");
        let mut fname: String = raw_name
            .chars()
            .filter(|c| c.is_ascii_alphanumeric() || *c == '.' || *c == '-' || *c == '_')
            .collect();
        if !fname.to_ascii_lowercase().ends_with(".exe") {
            fname = format!("update-{}.exe", sanitize_ver_for_url(&info.version_name));
        }
        let target = updates_dir.join(&fname);
        let _ = std::fs::remove_file(&target);
        let curl = find_curl();
        let target_s = target.to_string_lossy().to_string();
        let total = fetch_download_total(&curl, &info.download_url);
        let initial_pct = if total > 0 { Some(0) } else { None };
        post_update_progress_ex("正在下载更新包...", initial_pct, false, false);
        let spawn_res = std::process::Command::new(&curl)
            .args([
                "-fL".to_string(),
                "--connect-timeout".to_string(),
                "15".to_string(),
                "--max-time".to_string(),
                "900".to_string(),
                "--retry".to_string(),
                "1".to_string(),
                "-o".to_string(),
                target_s.clone(),
                info.download_url.clone(),
            ])
            .stdin(Stdio::null())
            .stdout(Stdio::null())
            .stderr(Stdio::null())
            .creation_flags(0x08000000)
            .spawn();
        let mut exit_ok = false;
        if let Ok(mut child) = spawn_res {
            let mut last_pct: i64 = -1;
            loop {
                match child.try_wait() {
                    Ok(Some(status)) => {
                        exit_ok = status.success();
                        break;
                    }
                    Ok(None) => {
                        if total > 0 {
                            let size = std::fs::metadata(&target).map(|m| m.len()).unwrap_or(0);
                            let pct = ((size.saturating_mul(100) / total).min(99)) as i64;
                            if pct != last_pct {
                                last_pct = pct;
                                post_update_progress_ex(
                                    &format!("正在下载更新包... {}%", pct),
                                    Some(pct as u32),
                                    false,
                                    false,
                                );
                            }
                        }
                        std::thread::sleep(std::time::Duration::from_millis(150));
                    }
                    Err(_) => break,
                }
            }
        }
        let size_ok = std::fs::metadata(&target)
            .map(|m| m.len() > 100 * 1024)
            .unwrap_or(false);
        if exit_ok && size_ok {
            post_update_progress_ex("下载完成，正在启动安装程序...", Some(100), false, false);
            let dir_s = dir.to_string_lossy().to_string();
            // 自动更新模式：安装程序打开更新界面并自动开始覆盖安装，展示安装进度后自动完成并重启应用
            let run_args = vec!["--auto-update".to_string(), format!("--dir={}", dir_s)];
            match win::spawn_background(&target_s, &run_args, &dir_s, None, None) {
                Ok(_) => {
                    // 安装程序已启动，退出当前应用以释放文件占用
                    send_ui("@@EXIT_FOR_UPDATE@@".to_string());
                }
                Err(_) => {
                    UPDATE_DOWNLOADING.store(false, Ordering::SeqCst);
                    post_update_progress("启动更新安装程序失败，请稍后重试", true, true);
                }
            }
        } else {
            let _ = std::fs::remove_file(&target);
            UPDATE_DOWNLOADING.store(false, Ordering::SeqCst);
            post_update_progress("更新包下载失败，请检查网络连接后重试", true, true);
        }
    });
}

/// 在线更新提示弹窗 HTML（__THEME__ 为主题色占位，构建时随启动器一起编译）
const UPDATE_HTML: &str = include_str!("setting/update.html");

/// 页面加载失败提示页 HTML（{{TITLE}} 为窗口标题占位）
const ERROR_HTML: &str = include_str!("setting/error.html");

/// 在线更新桥接脚本：更新提示弹窗与下载进度更新（随页面加载注入）
const UPDATE_BRIDGE_JS: &str = include_str!("script/update-bridge.js");

/// 待办通知监听：软件内提醒始终保留；开启 Windows 系统通知时一并向系统级通知转发
const NOTIFY_WATCH_JS: &str = include_str!("script/notify-watch.js");

fn inject_notify_watcher() {
    if !webview::is_ready() {
        return;
    }
    let flag = if NOTIFY_WINDOWS.load(Ordering::SeqCst) { "true" } else { "false" };
    let js = NOTIFY_WATCH_JS.replace("__NOTIFYWIN__", flag);
    unsafe {
        webview::execute_script(&js);
    }
}

/// 应用设置弹层 HTML（外置文件，构建时随启动器一起编译）
const SETTINGS_HTML: &str = include_str!("setting/setting.html");

/// 标题栏设置齿轮弹层（左侧选项卡 + 右侧内容）
const SETTINGS_OVERLAY_JS: &str = include_str!("script/settings.js");

/// 登录页自动填充 / 自动登录（含验证码自动填写与主动退出后的仅填充模式）
const AUTO_LOGIN_JS: &str = include_str!("script/auto-login.js");

fn js_string(s: &str) -> String {
    let mut out = String::with_capacity(s.len() + 2);
    out.push('"');
    for c in s.chars() {
        match c {
            '\\' => out.push_str("\\\\"),
            '"' => out.push_str("\\\""),
            '\n' => out.push_str("\\n"),
            '\r' => out.push_str("\\r"),
            '\t' => out.push_str("\\t"),
            '<' => out.push_str("\\u003c"),
            '>' => out.push_str("\\u003e"),
            '&' => out.push_str("\\u0026"),
            c if (c as u32) < 0x20 || c == '\u{2028}' || c == '\u{2029}' => {
                out.push_str(&format!("\\u{:04x}", c as u32));
            }
            c => out.push(c),
        }
    }
    out.push('"');
    out
}

fn save_auto_login(user: &str, pass: &str) {
    let mut cfg = config_snapshot();
    if user.is_empty() && pass.is_empty() {
        cfg.auto_login_user.clear();
        cfg.auto_login_pass.clear();
        if let Ok(mut g) = AUTO_LOGIN.lock() {
            *g = None;
        }
    } else {
        cfg.auto_login_user = user.to_string();
        cfg.auto_login_pass = pass.to_string();
        if let Ok(mut g) = AUTO_LOGIN.lock() {
            *g = Some((user.to_string(), pass.to_string()));
        }
    }
    persist_config(cfg);
}

fn open_settings_overlay() {
    let (user, pass) = AUTO_LOGIN
        .lock()
        .ok()
        .and_then(|g| g.clone())
        .unwrap_or_default();
    let auto_on = AUTO_LOGIN_ENABLED.load(Ordering::SeqCst);
    let autostart = is_autostart_enabled();
    let notify_win = NOTIFY_WINDOWS.load(Ordering::SeqCst);
    let theme = current_theme_hex();
    let auto_update = AUTO_UPDATE_ENABLED.load(Ordering::SeqCst);
    let update_base = update_base_url();
    let upd_status = if update_base.is_empty() {
        "未配置在线更新地址，无法检查更新".to_string()
    } else {
        "点击「检查更新」获取最新版本".to_string()
    };
    let js = SETTINGS_OVERLAY_JS
        .replace(
            "__SETTINGS_HTML__",
            &js_string(&SETTINGS_HTML.replace("__UPDATESTATUS__", &upd_status)),
        )
        .replace("__USER__", &js_string(&user))
        .replace("__PASS__", &js_string(&pass))
        .replace("__AUTOLOGIN__", if auto_on { "true" } else { "false" })
        .replace("__AUTOSTART__", if autostart { "true" } else { "false" })
        .replace("__NOTIFYWIN__", if notify_win { "true" } else { "false" })
        .replace("__THEME__", &js_string(&theme))
        .replace("__AUTOUPDATE__", if auto_update { "true" } else { "false" })
        .replace(
            "__UPDATEINTERVAL__",
            &UPDATE_INTERVAL_MINUTES.load(Ordering::SeqCst).to_string(),
        )
        .replace("__UPDATEBASE__", &js_string(&update_base))
        .replace("__UPDATESTATUS__", &js_string(&upd_status))
        .replace("__APPVERSION__", &js_string(&app_version()))
        .replace("__APPNAME__", &js_string(&base_app_name()))
        .replace(
            "__ABOUTNAME__",
            &js_string(&ABOUT_NAME_EMBED.lock().map(|g| g.clone()).unwrap_or_default()),
        )
        .replace(
            "__ABOUTURL__",
            &js_string(&ABOUT_URL_EMBED.lock().map(|g| g.clone()).unwrap_or_default()),
        );
    unsafe {
        webview::execute_script(&js);
    }
}

fn on_settings_clicked() {
    if !webview::is_ready() {
        PENDING_SETTINGS.store(true, Ordering::SeqCst);
        return;
    }
    open_settings_overlay();
}

fn on_refresh_clicked() {
    if !webview::is_ready() {
        return;
    }
    unsafe {
        webview::reload();
    }
}

fn try_auto_login() {
    if !AUTO_LOGIN_ENABLED.load(Ordering::SeqCst) {
        return;
    }
    let creds = match AUTO_LOGIN.lock().ok().and_then(|g| g.clone()) {
        Some(c) => c,
        None => return,
    };
    let user = creds.0.trim();
    if user.is_empty() || !webview::is_ready() {
        return;
    }
    let js = AUTO_LOGIN_JS
        .replace("__USER__", &js_string(user))
        .replace("__PASS__", &js_string(&creds.1));
    unsafe {
        webview::execute_script(&js);
    }
}

fn base_app_name() -> String {
    if LINK_MODE.load(Ordering::SeqCst) {
        let t = LINK_TITLE.lock().unwrap().clone();
        if !t.is_empty() {
            return t;
        }
    }
    let name = LOCAL_APP_NAME.lock().map(|g| g.clone()).unwrap_or_default();
    let name = name.trim().to_string();
    if name.is_empty() { "xbCode".to_string() } else { name }
}

fn app_version() -> String {
    let version = if LINK_MODE.load(Ordering::SeqCst) {
        LINK_VERSION.lock().map(|g| g.clone()).unwrap_or_default()
    } else {
        LOCAL_APP_VERSION.lock().map(|g| g.clone()).unwrap_or_default()
    };
    version.trim().to_string()
}

fn app_title() -> String {
    // 任务栏窗口标题与托盘提示始终显示「应用名称 + 版本号」
    format_app_title(&base_app_name(), &app_version())
}

fn link_url() -> String {
    LINK_URL.lock().map(|g| g.clone()).unwrap_or_default()
}

fn fnv_key(text: &str) -> String {
    let mut h: u64 = 0xcbf29ce484222325;
    for b in text.bytes() {
        h ^= b as u64;
        h = h.wrapping_mul(0x100000001b3);
    }
    format!("{:08x}", h as u32)
}

/// 读取内嵌的网页应用尾部信息（url、应用名称、版本号、在线更新地址与 WebView2Loader.dll）
fn read_link_footer() -> Option<(String, String, String, String, String, String, String)> {
    let path = exe_path();
    let mut f = File::open(&path).ok()?;
    let total = f.metadata().ok()?.len();
    if total < 64 {
        return None;
    }
    f.seek(SeekFrom::End(-16)).ok()?;
    let mut trailer = [0u8; 16];
    f.read_exact(&mut trailer).ok()?;
    if &trailer[8..16] != LINK_MAGIC {
        return None;
    }
    let meta_len = u32::from_le_bytes([trailer[0], trailer[1], trailer[2], trailer[3]]) as u64;
    let loader_len = u32::from_le_bytes([trailer[4], trailer[5], trailer[6], trailer[7]]) as u64;
    if meta_len == 0 || meta_len > 64 * 1024 || loader_len < 1024 || loader_len > 32 * 1024 * 1024 {
        return None;
    }
    if 16 + meta_len + loader_len >= total {
        return None;
    }
    let loader_off = total - 16 - loader_len;
    let meta_off = loader_off - meta_len;
    let mut meta_buf = vec![0u8; meta_len as usize];
    f.seek(SeekFrom::Start(meta_off)).ok()?;
    f.read_exact(&mut meta_buf).ok()?;
    let meta = String::from_utf8_lossy(&meta_buf).to_string();
    let mut lines = meta.split('\n');
    let url = lines.next().unwrap_or("").trim().to_string();
    if url.is_empty() {
        return None;
    }
    let mut title = lines.next().unwrap_or("").trim().to_string();
    if title.is_empty() {
        title = url.clone();
    }
    let version = lines.next().unwrap_or("").trim().to_string();
    let update_base = lines.next().unwrap_or("").trim().to_string();
    // 打包时固化的版权信息（组织名称、组织链接），用于系统版本页展示
    let about_name = lines.next().unwrap_or("").trim().to_string();
    let about_url = lines.next().unwrap_or("").trim().to_string();
    // 已安装目录中存在 WebView2Loader.dll 时直接使用，无需再释放到 LocalAppData
    let local_loader = exe_dir().join("WebView2Loader.dll");
    if file_exists(&local_loader) {
        return Some((
            url,
            title,
            version,
            update_base,
            about_name,
            about_url,
            local_loader.to_string_lossy().to_string(),
        ));
    }
    let mut loader_buf = vec![0u8; loader_len as usize];
    f.seek(SeekFrom::Start(loader_off)).ok()?;
    f.read_exact(&mut loader_buf).ok()?;
    let base = std::env::var("LOCALAPPDATA")
        .map(PathBuf::from)
        .unwrap_or_else(|_| std::env::temp_dir());
    let cache_dir = base.join("XbCodeLink");
    let _ = create_dir_all(&cache_dir);
    let loader_path = cache_dir.join(format!("WebView2Loader-{}.dll", loader_len));
    let need_write = !file_exists(&loader_path)
        || std::fs::metadata(&loader_path).map(|m| m.len()).unwrap_or(0) != loader_len;
    if need_write {
        let _ = std::fs::write(&loader_path, &loader_buf);
    }
    Some((
        url,
        title,
        version,
        update_base,
        about_name,
        about_url,
        loader_path.to_string_lossy().to_string(),
    ))
}

struct EnvInfo {
    dir: PathBuf,
    port: u16,
    admin_path: String,
}

static ENV_INFO: Mutex<Option<EnvInfo>> = Mutex::new(None);

fn send_ui(msg: String) {
    if let Ok(mut q) = UI_QUEUE.lock() {
        q.push_back(msg);
    }
    let hwnd = HWND_STATE.load(Ordering::SeqCst) as HWND;
    if !hwnd.is_null() {
        unsafe {
            PostMessageW(hwnd, WM_UI_EVENT, 0, 0);
        }
    }
}

fn send_status(state: &str, message: &str, log: &str) {
    send_ui(format!(
        "{{\"event\":\"status\",\"state\":\"{}\",\"message\":\"{}\",\"log\":\"{}\"}}",
        json_escape(state),
        json_escape(message),
        json_escape(log)
    ));
}

/// 缓出曲线（先快后慢），让托盘动画更自然
fn anim_ease(p: f32) -> f32 {
    let inv = 1.0 - p;
    1.0 - inv * inv * inv
}

/// 终止当前动画并清理计时器
fn cancel_anim(hwnd: HWND) {
    if let Ok(mut g) = WINDOW_ANIM.lock() {
        *g = None;
    }
    unsafe {
        KillTimer(hwnd, ANIM_TIMER_ID);
    }
}

/// 立即结束出现动画：复位到最终位置与不透明状态
fn finish_show_now(hwnd: HWND, anim: &WindowAnim) {
    unsafe {
        SetWindowPos(
            hwnd,
            null_mut(),
            anim.base.left,
            anim.base.top,
            0,
            0,
            SWP_NOSIZE | SWP_NOZORDER | SWP_NOACTIVATE,
        );
        set_window_alpha(hwnd, 255);
    }
}

/// 立即结束隐藏动画：隐藏窗口并还原原有位置与最大化标记
fn finish_hide_now(hwnd: HWND, anim: &WindowAnim) {
    unsafe {
        ShowWindow(hwnd, SW_HIDE);
        let mut wp = anim.placement;
        // 以 SW_HIDE 写回放置信息：修正动画位移对“还原位置”的影响且保持隐藏
        wp.showCmd = SW_HIDE as u32;
        SetWindowPlacement(hwnd, &wp);
        set_window_alpha(hwnd, 255);
    }
}

/// 收起至托盘完成后的托盘气泡提示
fn show_tray_hint(hwnd: HWND) {
    if TRAY_ADDED.load(Ordering::SeqCst) {
        let mut data = tray_icon_data(hwnd);
        data.uFlags = NIF_INFO;
        let title = app_title();
        if LINK_MODE.load(Ordering::SeqCst) {
            copy_utf8_to_wide_buf("程序仍在系统托盘运行，点击托盘图标可重新打开页面。", &mut data.szInfo);
        } else {
            let info = format!("{} 服务仍在后台运行，点击托盘图标可重新打开管理后台。", base_app_name());
            copy_utf8_to_wide_buf(&info, &mut data.szInfo);
        }
        let info_title = format!("{} 已最小化到系统托盘", title);
        copy_utf8_to_wide_buf(&info_title, &mut data.szInfoTitle);
        data.dwInfoFlags = NIIF_INFO;
        unsafe {
            Shell_NotifyIconW(NIM_MODIFY, &data);
        }
    }
}

/// 从托盘 / 最小化状态唤起主窗口（淡入 + 从托盘方向滑入）
fn show_main_window() {
    let hwnd = HWND_STATE.load(Ordering::SeqCst) as HWND;
    if hwnd.is_null() {
        return;
    }
    let visible = unsafe { IsWindowVisible(hwnd) } != 0;
    let iconic = unsafe { IsIconic(hwnd) } != 0;

    // 正在播放动画时：隐藏动画先立即结束，出现动画直接激活前台
    let current = WINDOW_ANIM.lock().ok().and_then(|g| *g);
    if let Some(a) = current {
        if a.showing {
            unsafe { SetForegroundWindow(hwnd); }
            return;
        }
        cancel_anim(hwnd);
        finish_hide_now(hwnd, &a);
    }

    // 已经可见且未最小化：仅激活到前台
    if visible && !iconic {
        unsafe { SetForegroundWindow(hwnd); }
        return;
    }

    let was_hidden = !visible;
    unsafe {
        set_window_alpha(hwnd, 0);
        if was_hidden {
            if LAST_WAS_MAXIMIZED.load(Ordering::SeqCst) {
                ShowWindow(hwnd, SW_SHOWMAXIMIZED);
            } else {
                ShowWindow(hwnd, SW_SHOWNOACTIVATE);
            }
        } else if iconic {
            ShowWindow(hwnd, SW_RESTORE);
        }
        let mut base = RECT::default();
        GetWindowRect(hwnd, &mut base);
        // 起始位置偏向托盘方向，随后动画滑回原始位置
        SetWindowPos(
            hwnd,
            null_mut(),
            base.left + ANIM_DX,
            base.top + ANIM_DY,
            0,
            0,
            SWP_NOSIZE | SWP_NOZORDER | SWP_NOACTIVATE,
        );
        let mut wp: WINDOWPLACEMENT = std::mem::zeroed();
        wp.length = std::mem::size_of::<WINDOWPLACEMENT>() as u32;
        if let Ok(mut g) = WINDOW_ANIM.lock() {
            *g = Some(WindowAnim {
                showing: true,
                start_ms: GetTickCount(),
                base,
                placement: wp,
            });
        }
        SetTimer(hwnd, ANIM_TIMER_ID, 15, null_mut());
        SetForegroundWindow(hwnd);
    }
}

/// 托盘动画计时器回调：驱动透明度与位置逐帧变化
fn anim_on_timer(hwnd: HWND) {
    let mut finished_hide: Option<WindowAnim> = None;
    if let Ok(mut g) = WINDOW_ANIM.lock() {
        if let Some(a) = g.as_mut() {
            let elapsed = unsafe { GetTickCount() }.wrapping_sub(a.start_ms);
            let p = (elapsed as f32 / ANIM_MS as f32).min(1.0);
            let e = anim_ease(p);
            let (alpha, dx, dy) = if a.showing {
                (
                    255.0 * e,
                    (1.0 - e) * ANIM_DX as f32,
                    (1.0 - e) * ANIM_DY as f32,
                )
            } else {
                (
                    255.0 * (1.0 - e),
                    e * ANIM_DX as f32,
                    e * ANIM_DY as f32,
                )
            };
            let alpha = alpha.round().clamp(0.0, 255.0) as u8;
            let dx = dx.round() as i32;
            let dy = dy.round() as i32;
            unsafe {
                set_window_alpha(hwnd, alpha);
                if p < 1.0 && (dx != 0 || dy != 0) {
                    SetWindowPos(
                        hwnd,
                        null_mut(),
                        a.base.left + dx,
                        a.base.top + dy,
                        0,
                        0,
                        SWP_NOSIZE | SWP_NOZORDER | SWP_NOACTIVATE,
                    );
                }
            }
            if p >= 1.0 {
                let finished = *a;
                unsafe { KillTimer(hwnd, ANIM_TIMER_ID); }
                if finished.showing {
                    finish_show_now(hwnd, &finished);
                } else {
                    finished_hide = Some(finished);
                }
                *g = None;
            }
        } else {
            unsafe { KillTimer(hwnd, ANIM_TIMER_ID); }
        }
    }
    if let Some(a) = finished_hide {
        finish_hide_now(hwnd, &a);
        show_tray_hint(hwnd);
    }
}

fn tray_icon_data(hwnd: HWND) -> NOTIFYICONDATAW {
    let mut data: NOTIFYICONDATAW = unsafe { std::mem::zeroed() };
    data.cbSize = std::mem::size_of::<NOTIFYICONDATAW>() as u32;
    data.hWnd = hwnd;
    data.uID = TRAY_ID;
    data.uFlags = NIF_MESSAGE | NIF_ICON | NIF_TIP;
    data.uCallbackMessage = WM_TRAY;
    data.hIcon = unsafe { app_icon() };
    let title = app_title();
    copy_utf8_to_wide_buf(&title, &mut data.szTip);
    data
}

fn add_tray(hwnd: HWND) {
    let mut data = tray_icon_data(hwnd);
    data.uFlags |= NIF_TIP;
    data.szTip[0] = 0;
    let title = app_title();
    copy_utf8_to_wide_buf(&title, &mut data.szTip);
    unsafe {
        let ok = Shell_NotifyIconW(NIM_ADD, &data) != 0;
        debug_log(&format!("[launcher] tray add ok={}", ok));
        if ok {
            TRAY_ADDED.store(true, Ordering::SeqCst);
        }
    }
}

/// 关闭按钮 / 托盘最小化：淡出 + 向托盘方向滑出后隐藏到托盘
fn hide_to_tray(hwnd: HWND) {
    if hwnd.is_null() || unsafe { IsWindowVisible(hwnd) } == 0 {
        return;
    }
    // 若正在播放动画，先立即结束上一段动画
    let current = WINDOW_ANIM.lock().ok().and_then(|g| *g);
    if let Some(a) = current {
        cancel_anim(hwnd);
        if a.showing {
            finish_show_now(hwnd, &a);
        } else {
            // 已经在执行隐藏动画，无需重复触发
            return;
        }
    }
    let mut base = RECT::default();
    let mut wp: WINDOWPLACEMENT = unsafe { std::mem::zeroed() };
    wp.length = std::mem::size_of::<WINDOWPLACEMENT>() as u32;
    let was_max = unsafe { IsZoomed(hwnd) } != 0 && unsafe { IsIconic(hwnd) } == 0;
    unsafe {
        GetWindowRect(hwnd, &mut base);
        GetWindowPlacement(hwnd, &mut wp);
    }
    LAST_WAS_MAXIMIZED.store(was_max, Ordering::SeqCst);
    if let Ok(mut g) = WINDOW_ANIM.lock() {
        *g = Some(WindowAnim {
            showing: false,
            start_ms: unsafe { GetTickCount() },
            base,
            placement: wp,
        });
    }
    unsafe {
        SetTimer(hwnd, ANIM_TIMER_ID, 15, null_mut());
    }
}

fn show_tray_menu(hwnd: HWND) {
    unsafe {
        let menu = CreatePopupMenu();
        if menu.is_null() {
            return;
        }
        if LINK_MODE.load(Ordering::SeqCst) {
            AppendMenuW(menu, MF_STRING, CMD_OPEN, wide("打开页面").as_ptr());
            AppendMenuW(menu, MF_STRING, CMD_EXIT, wide("退出").as_ptr());
        } else {
            AppendMenuW(menu, MF_STRING, CMD_OPEN, wide("打开管理后台").as_ptr());
            AppendMenuW(menu, MF_STRING, CMD_EXIT, wide("退出（停止服务）").as_ptr());
        }
        let mut pt = POINT::default();
        GetCursorPos(&mut pt);
        SetForegroundWindow(hwnd);
        TrackPopupMenu(menu, TPM_RIGHTBUTTON | TPM_LEFTALIGN, pt.x, pt.y, 0, hwnd, null_mut());
        DestroyMenu(menu);
    }
}

fn stop_service() {
    let pid = CHILD_PID.swap(0, Ordering::SeqCst);
    if pid != 0 {
        unsafe {
            let h = pid as HANDLE;
            TerminateProcess(h, 0);
            CloseHandle(h);
        }
    }
    SERVICE_STARTED.store(false, Ordering::SeqCst);
}

fn exit_app(hwnd: HWND) {
    stop_service();
    unsafe {
        if TRAY_ADDED.swap(false, Ordering::SeqCst) {
            let data = tray_icon_data(hwnd);
            Shell_NotifyIconW(NIM_DELETE, &data);
        }
        webview::close();
        DestroyWindow(hwnd);
    }
}

fn read_log_tail(dir: &std::path::Path) -> String {
    let mut out = String::new();
    for name in ["serve-stderr.log", "serve-stdout.log"] {
        if let Some(text) = read_text_file(&dir.join("runtime").join("logs").join(name)) {
            let tail: Vec<&str> = text.lines().rev().take(12).collect();
            if !tail.is_empty() {
                if !out.is_empty() {
                    out.push('\n');
                }
                for line in tail.into_iter().rev() {
                    out.push_str(line);
                    out.push('\n');
                }
            }
        }
    }
    out.trim().to_string()
}

fn start_service_async() {
    if SERVICE_STARTED.swap(true, Ordering::SeqCst) {
        return;
    }
    let info = {
        let guard = ENV_INFO.lock().unwrap();
        match guard.as_ref() {
            Some(i) => (i.dir.clone(), i.port, i.admin_path.clone()),
            None => return,
        }
    };
    let starting_text = format!("正在启动 {} 服务...", base_app_name());
    send_status("starting", &starting_text, "");
    std::thread::spawn(move || {
        let (dir, port, admin_path) = info;
        if !port_open(port) {
            let logs = dir.join("runtime").join("logs");
            let _ = create_dir_all(&logs);
            let xbcode = dir.join("xbcode.exe");
            if !file_exists(&xbcode) {
                SERVICE_STARTED.store(false, Ordering::SeqCst);
                send_status("error", "未找到程序文件 xbcode.exe，请重新安装。", "");
                return;
            }
            let res = spawn_background(
                &xbcode.to_string_lossy(),
                &["xb-serve".to_string()],
                &dir.to_string_lossy(),
                Some(&logs.join("serve-stdout.log")),
                Some(&logs.join("serve-stderr.log")),
            );
            match res {
                Ok(child) => {
                    CHILD_PID.store(child.handle as usize, Ordering::SeqCst);
                }
                Err(e) => {
                    SERVICE_STARTED.store(false, Ordering::SeqCst);
                    send_status("error", &format!("启动服务进程失败：{}", e), "");
                    return;
                }
            }
            let mut waited = 0u32;
            while waited < 45000 {
                if port_open(port) {
                    break;
                }
                std::thread::sleep(std::time::Duration::from_millis(300));
                waited += 300;
            }
        }
        if port_open(port) {
            let path = admin_path.trim_matches('/');
            let admin_path = if path.is_empty() { "backend" } else { path };
            // 直接进入登录路由，避免路由守卫把 redirect=/ 写入地址栏（否则登录页会出现「返回」按钮并可跳到 / 前台首页）
            let url = format!("http://127.0.0.1:{}/{}/#/login", port, admin_path);
            debug_log(&format!("[launcher] navigate {}", url));
            send_ui(format!("@@NAV@@{}", url));
        } else {
            SERVICE_STARTED.store(false, Ordering::SeqCst);
            let log = read_log_tail(&dir);
            send_status(
                "error",
                &format!("服务启动超时（端口 {}），请查看安装目录下 runtime/logs/serve-stderr.log。", port),
                &log,
            );
        }
    });
}

extern "system" fn wndproc(hwnd: HWND, msg: u32, wp: WPARAM, lp: LPARAM) -> LRESULT {
    if let Some(r) = unsafe { win::chrome_on_message(hwnd, msg, wp, lp) } {
        return r;
    }
    match msg {
        WM_GETMINMAXINFO => {
            unsafe {
                let mmi = lp as *mut MINMAXINFO;
                if !mmi.is_null() {
                    (*mmi).ptMinTrackSize = POINT { x: 980, y: 640 };
                    win::apply_workarea_max_bounds(hwnd, mmi);
                }
            }
            0
        }
        WM_SIZE => {
            unsafe {
                // 最大化时确保窗口不超出工作区，避免遮挡任务栏
                win::ensure_maximized_in_workarea(hwnd);
                webview::resize(hwnd);
            }
            0
        }
        WM_CLOSE => {
            hide_to_tray(hwnd);
            0
        }
        WM_TIMER => {
            if wp == ANIM_TIMER_ID {
                anim_on_timer(hwnd);
                0
            } else {
                unsafe { win::DefWindowProcW(hwnd, msg, wp, lp) }
            }
        }
        WM_UI_EVENT => {
            let pending: Vec<String> = {
                let mut q = UI_QUEUE.lock().unwrap();
                q.drain(..).collect()
            };
            let mut exit_for_update = false;
            for item in pending {
                if item == "@@EXIT_FOR_UPDATE@@" {
                    exit_for_update = true;
                    break;
                }
                unsafe {
                    if let Some(js) = item.strip_prefix("@@JS@@") {
                        webview::execute_script(js);
                    } else if let Some(url) = item.strip_prefix("@@NAV@@") {
                        NAV_REAL_STARTED.store(true, Ordering::SeqCst);
                        webview::navigate(url);
                    } else {
                        webview::post_json(&item);
                    }
                }
            }
            if exit_for_update {
                exit_app(hwnd);
            }
            0
        }
        WM_TRAY => {
            let event = (lp & 0xFFFF) as u32;
            match event {
                0x0201 | 0x0203 => {
                    show_main_window();
                }
                0x0205 => {
                    show_tray_menu(hwnd);
                }
                _ => {}
            }
            0
        }
        WM_COMMAND => {
            let id = wp & 0xFFFF;
            if id == CMD_OPEN {
                show_main_window();
            } else if id == CMD_EXIT {
                exit_app(hwnd);
            }
            0
        }
        WM_DESTROY => {
            stop_service();
            HWND_STATE.store(0, Ordering::SeqCst);
            unsafe {
                PostQuitMessage(0);
            }
            0
        }
        _ => unsafe { DefWindowProcW(hwnd, msg, wp, lp) },
    }
}

fn on_nav_done(ok: bool) {
    if ok {
        if LINK_MODE.load(Ordering::SeqCst) {
            SHOWING_ERROR.store(false, Ordering::SeqCst);
        }
        if PENDING_SETTINGS.swap(false, Ordering::SeqCst) {
            open_settings_overlay();
        }
        // 页面加载完成后尝试自动登录（本地后台与网页应用通用）
        try_auto_login();
        // 注入待办通知监听（Windows 通知模式时拦截软件内弹窗并转发系统通知）
        inject_notify_watcher();
        // 注入在线更新桥接脚本
        inject_update_bridge();
        // 实际应用页面加载完成后按设置自动检查更新
        if NAV_REAL_STARTED.load(Ordering::SeqCst) {
            maybe_auto_check_update(false);
        }
        return;
    }
    if !LINK_MODE.load(Ordering::SeqCst) {
        return;
    }
    if SHOWING_ERROR.swap(true, Ordering::SeqCst) {
        return;
    }
    let title = app_title();
    let html = ERROR_HTML.replace("{{TITLE}}", &title);
    unsafe {
        webview::navigate_to_string(&html);
    }
}

fn on_web_ready() {
    if LINK_MODE.load(Ordering::SeqCst) {
        SHOWING_ERROR.store(false, Ordering::SeqCst);
        let url = link_url();
        NAV_REAL_STARTED.store(true, Ordering::SeqCst);
        unsafe {
            webview::navigate(&url);
        }
        return;
    }
    let html = {
        let guard = ENV_INFO.lock().unwrap();
        let icon_url = guard
            .as_ref()
            .and_then(|info| std::fs::read(info.dir.join("logo.png")).ok())
            .map(|bytes| format!("data:image/png;base64,{}", base64_encode(&bytes)))
            .unwrap_or_default();
        SPLASH_HTML
            .replace("{{ICON}}", &icon_url)
            .replace("{{TITLE}}", &app_title())
    };
    unsafe {
        webview::navigate_to_string(&html);
    }
}

fn on_web_message(raw: &str) {
    // 设置弹层保存：settings_save\nkey=value...
    if raw.split('\n').next().map(|s| s.trim()) == Some("settings_save") {
        on_settings_save(raw);
        return;
    }
    // 待办事项通知：notify_todo\n内容
    if raw.split('\n').next().map(|s| s.trim()) == Some("notify_todo") {
        let body = raw
            .split_once('\n')
            .map(|(_, b)| b.replace(['\r', '\n'], " "))
            .unwrap_or_default();
        let body = body.trim();
        if !body.is_empty() {
            show_system_notification("待办事项提醒", body);
        }
        return;
    }
    // 手动检查更新：check_update
    if raw.trim().lines().next().map(|s| s.trim()) == Some("check_update") {
        std::thread::spawn(|| check_update_remote(true));
        return;
    }
    // 下载并安装更新：download_update
    if raw.trim().lines().next().map(|s| s.trim()) == Some("download_update") {
        start_download_update();
        return;
    }
    // 兼容旧版设置弹层保存：settings\n账号\n密码
    let parts: Vec<&str> = raw.splitn(3, '\n').collect();
    if parts.first().map(|s| s.trim() == "settings").unwrap_or(false) {
        let user = parts
            .get(1)
            .map(|s| s.trim_end_matches('\r').trim().to_string())
            .unwrap_or_default();
        let pass = parts
            .get(2)
            .map(|s| s.trim_end_matches('\r').to_string())
            .unwrap_or_default();
        save_auto_login(&user, &pass);
        try_auto_login();
        return;
    }
    let cmd = raw.trim().split('\n').next().unwrap_or("").trim();
    debug_log(&format!("[launcher] message: {}", cmd));
    if LINK_MODE.load(Ordering::SeqCst) {
        if cmd == "retry" {
            SHOWING_ERROR.store(false, Ordering::SeqCst);
            let url = link_url();
            unsafe {
                webview::navigate(&url);
            }
        }
        return;
    }
    match cmd {
        "ready" => {
            if !SERVICE_STARTED.load(Ordering::SeqCst) {
                start_service_async();
            }
        }
        "retry" => {
            if !SERVICE_STARTED.load(Ordering::SeqCst) {
                start_service_async();
            }
        }
        "close" => {
            let hwnd = HWND_STATE.load(Ordering::SeqCst) as HWND;
            if !hwnd.is_null() {
                unsafe {
                    PostMessageW(hwnd, WM_CLOSE, 0, 0);
                }
            }
        }
        _ => {}
    }
}

fn main() {
    unsafe {
        SetProcessDPIAware();
        CoInitializeEx(null_mut(), 2);
    }
    debug_log("[launcher] start");
    let link = read_link_footer();
    let dir = exe_dir();
    if let Ok(mut d) = AUTO_LOGIN_DIR.lock() {
        *d = dir.clone();
    }
    // 加载统一配置 config.json
    let mut app_cfg = read_app_config(&dir);
    // 自动登录账号
    if let Ok(mut c) = AUTO_LOGIN.lock() {
        if app_cfg.auto_login_user.trim().is_empty() {
            *c = None;
        } else {
            *c = Some((app_cfg.auto_login_user.clone(), app_cfg.auto_login_pass.clone()));
        }
    }
    // 应用桌面设置（自动登录开关 / 通知方式 / 自动更新 / 主题色）
    AUTO_LOGIN_ENABLED.store(app_cfg.autologin, Ordering::SeqCst);
    NOTIFY_WINDOWS.store(app_cfg.notify_windows, Ordering::SeqCst);
    AUTO_UPDATE_ENABLED.store(app_cfg.autoupdate, Ordering::SeqCst);
    let update_interval = normalize_update_interval(app_cfg.update_interval);
    app_cfg.update_interval = update_interval;
    UPDATE_INTERVAL_MINUTES.store(update_interval as usize, Ordering::SeqCst);
    if let Ok(mut g) = THEME_HEX.lock() {
        *g = app_cfg.theme.clone();
    }
    // 在线更新地址：config.json 优先，其次内嵌网页应用元信息
    let mut update_base = app_cfg.update_base_url.trim().to_string();
    if update_base.is_empty() {
        if let Some((_, _, _, link_base, _, _, _)) = &link {
            update_base = link_base.trim().to_string();
        }
    }
    app_cfg.update_base_url = update_base.clone();
    let has_update_base = !update_base.is_empty();
    if let Ok(mut g) = UPDATE_BASE_URL.lock() {
        *g = update_base;
    }
    if !has_update_base {
        // 打包时未配置在线更新地址：自动更新始终保持关闭
        AUTO_UPDATE_ENABLED.store(false, Ordering::SeqCst);
        app_cfg.autoupdate = false;
    }
    // 版权信息：config.json 优先，其次内嵌网页应用元信息
    let mut about_name = app_cfg.about_name.trim().to_string();
    let mut about_url = app_cfg.about_url.trim().to_string();
    if let Some((_, _, _, _, link_about_name, link_about_url, _)) = &link {
        if about_name.is_empty() {
            about_name = link_about_name.trim().to_string();
        }
        if about_url.is_empty() {
            about_url = link_about_url.trim().to_string();
        }
    }
    app_cfg.about_name = about_name.clone();
    app_cfg.about_url = about_url.clone();
    if let Ok(mut g) = ABOUT_NAME_EMBED.lock() {
        *g = about_name;
    }
    if let Ok(mut g) = ABOUT_URL_EMBED.lock() {
        *g = about_url;
    }
    if let Some((r, g, b)) = parse_hex_color(&current_theme_hex()) {
        win::set_theme_color(r, g, b);
    }
    // 应用名称与版本号：本地部署取统一配置，网页应用取内嵌元信息
    let local_app_title = if link.is_none() {
        let mut name = app_cfg.app_name.trim().to_string();
        if name.is_empty() {
            name = "xbCode".to_string();
        }
        let version = app_cfg.app_version.trim().to_string();
        app_cfg.app_name = name.clone();
        app_cfg.app_version = version.clone();
        if let Ok(mut g) = LOCAL_APP_NAME.lock() {
            *g = name.clone();
        }
        if let Ok(mut g) = LOCAL_APP_VERSION.lock() {
            *g = version.clone();
        }
        format_app_title(&name, &version)
    } else {
        if app_cfg.app_name.trim().is_empty() {
            if let Some((_, title, _, _, _, _, _)) = &link {
                app_cfg.app_name = title.clone();
            }
        }
        if app_cfg.app_version.trim().is_empty() {
            if let Some((_, _, version, _, _, _, _)) = &link {
                app_cfg.app_version = version.clone();
            }
        }
        String::new()
    };
    // 回写统一配置（补齐元信息回退值）
    if let Ok(mut g) = APP_CONFIG.lock() {
        *g = Some(app_cfg.clone());
    }
    write_app_config(&dir, &app_cfg);
    register_install_record(&dir, &app_cfg.app_name, &app_cfg.package_name, &app_cfg.app_version);
    let (class_name, window_title, mutex_key) = if let Some((url, title, version, _, _, _, _)) = &link {
        LINK_MODE.store(true, Ordering::SeqCst);
        if let Ok(mut guard) = LINK_URL.lock() {
            *guard = url.clone();
        }
        if let Ok(mut guard) = LINK_TITLE.lock() {
            *guard = title.clone();
        }
        if let Ok(mut guard) = LINK_VERSION.lock() {
            *guard = version.clone();
        }
        let key = fnv_key(url);
        (
            format!("XbCodeLinkWindow{}", key),
            format_app_title(title, version),
            format!("Local\\XbCodeLinkMutex{}", key),
        )
    } else {
        (
            "XbCodeLauncherWindow".to_string(),
            local_app_title,
            "Local\\XbCodeLauncherMutex".to_string(),
        )
    };

    // 单实例控制：重复启动时唤起已有窗口
    let mutex_name = wide(&mutex_key);
    let _mutex = unsafe { CreateMutexW(null_mut(), 1, mutex_name.as_ptr()) };
    let already = unsafe { GetLastError() } == 183;
    if already {
        let cls = wide(&class_name);
        let existing = unsafe { FindWindowW(cls.as_ptr(), null()) };
        if !existing.is_null() {
            // 通过托盘唤醒消息走统一的动画唤起流程
            unsafe {
                PostMessageW(existing, WM_TRAY, 0, 0x0201);
            }
        }
        return;
    }

    let mut loader_path;
    let user_data;
    if let Some((_, _, _, _, _, _, link_loader)) = &link {
        loader_path = PathBuf::from(link_loader);
        let installed_loader = dir.join("WebView2Loader.dll");
        if file_exists(&installed_loader) {
            // 安装后的网页应用：浏览器数据存放在安装目录 runtime 下，卸载时随目录一并清理
            user_data = dir.join("runtime").join("webview");
        } else {
            let key = fnv_key(&link_url());
            let base = std::env::var("LOCALAPPDATA")
                .map(PathBuf::from)
                .unwrap_or_else(|_| std::env::temp_dir());
            user_data = base.join("XbCodeLink").join(key).join("WebView2");
        }
    } else {
        let env_path = dir.join(".env");
        if !file_exists(&env_path) {
            unsafe {
                show_message_box(
                    "未检测到安装配置 .env，请先运行安装程序完成安装。",
                    &app_title(),
                    MB_OK | MB_ICONERROR,
                );
            }
            return;
        }
        let port = port_from_nginx(&dir.join("nginx.conf")).unwrap_or(39000);
        let admin_path = env_value(&env_path, "ADMIN_URL").unwrap_or_else(|| "backend".to_string());
        *ENV_INFO.lock().unwrap() = Some(EnvInfo {
            dir: dir.clone(),
            port,
            admin_path,
        });
        loader_path = dir.join("WebView2Loader.dll");
        user_data = std::env::var("LOCALAPPDATA")
            .map(|p| PathBuf::from(p).join("XbCode").join("WebView2"))
            .unwrap_or_else(|_| dir.join("runtime").join("webview"));
    }

    let _ = create_dir_all(&user_data);

    // 标题栏右上角显示设置齿轮，用于配置自动登录账号密码；齿轮左侧为刷新按钮
    win::set_chrome_settings(Some(on_settings_clicked));
    win::set_chrome_refresh(Some(on_refresh_clicked));

    let hwnd = unsafe {
        let spec = WindowSpec {
            class_name: class_name.clone(),
            title: window_title.clone(),
            width: 1280,
            height: 820,
            style: WS_POPUP | WS_THICKFRAME | WS_SYSMENU | WS_MINIMIZEBOX | WS_MAXIMIZEBOX,
            ex_style: WS_EX_APPWINDOW | WS_EX_LAYERED,
            resizable: true,
            custom_chrome: true,
        };
        let hwnd = create_centered_window(&spec, wndproc);
        if hwnd.is_null() {
            return;
        }
        HWND_STATE.store(hwnd as usize, Ordering::SeqCst);
        // 分层窗口初始为完全不透明，后续用于托盘动画的透明度渐变
        win::enable_window_layered(hwnd);
        // 启动后自动最大化窗口
        ShowWindow(hwnd, SW_SHOWMAXIMIZED);
        UpdateWindow(hwnd);
        hwnd
    };

    add_tray(hwnd);
    webview::set_content_insets(0, TITLEBAR_HEIGHT, 0, 0);

    let loader_s = loader_path.to_string_lossy().to_string();
    let ud_s = user_data.to_string_lossy().to_string();
    let config = webview::WebViewConfig {
        menu_enabled: true,
        external_links: true,
        on_ready: on_web_ready,
        on_message: on_web_message,
        on_nav_done: Some(on_nav_done),
    };
    if let Err(e) = webview::init(hwnd, &loader_s, &ud_s, config) {
        debug_log(&format!("[launcher] webview init failed: {}", e));
        unsafe {
            show_message_box(&format!("初始化界面失败：{}", e), &window_title, MB_OK | MB_ICONERROR);
            let data = tray_icon_data(hwnd);
            Shell_NotifyIconW(NIM_DELETE, &data);
            DestroyWindow(hwnd);
        }
        return;
    }
    start_update_loop();
    unsafe {
        message_loop();
        webview::close();
    }
    debug_log("[launcher] exit");
}
