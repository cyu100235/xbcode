// xbCode Windows 安装器（Rust + WebView2）
// 将 build/xbcode.exe 打包生成的单文件安装包解包、写入安装目录并调用 xb-build-install 完成安装
#![windows_subsystem = "windows"]
#![allow(non_snake_case, non_camel_case_types, dead_code)]

mod webview;
mod win;

use std::collections::VecDeque;
use std::fs::{self, File};
use std::io::{Read, Seek, SeekFrom, Write};
use std::path::{Path, PathBuf};
use std::ptr::null_mut;
use std::sync::atomic::{AtomicUsize, Ordering};
use std::sync::Mutex;

use win::*;

const INSTALLER_HTML: &str = include_str!("ui/installer.html");
const FOOTER_MAGIC: &[u8; 8] = b"XBSETUP1";
const FOOTER_SIZE: u64 = 144;
const TRAILER_SIZE: u64 = 16;
const WM_UI_EVENT: u32 = WM_APP + 1;

#[derive(Clone, Copy)]
struct Payload {
    xbcode_off: u64,
    xbcode_len: u64,
    xbcode_crc: u32,
    launcher_off: u64,
    launcher_len: u64,
    launcher_crc: u32,
    loader_off: u64,
    loader_len: u64,
    loader_crc: u32,
    ico_off: u64,
    ico_len: u64,
    png_off: u64,
    png_len: u64,
    meta_off: u64,
    meta_len: u64,
    footer_off: u64,
    uninstall_off: u64,
    uninstall_len: u64,
    uninstall_crc: u32,
}

static HWND_STATE: AtomicUsize = AtomicUsize::new(0);
static UI_QUEUE: Mutex<VecDeque<String>> = Mutex::new(VecDeque::new());
static INIT_STATE: Mutex<Option<InitState>> = Mutex::new(None);
static APP_NAME: Mutex<String> = Mutex::new(String::new());
static APP_VERSION: Mutex<String> = Mutex::new(String::new());
static PACKAGE_NAME: Mutex<String> = Mutex::new(String::new());
static APP_MODE: Mutex<String> = Mutex::new(String::new());
static UPDATE_BASE_META: Mutex<Option<String>> = Mutex::new(None);
static ABOUT_NAME_META: Mutex<Option<String>> = Mutex::new(None);
static ABOUT_URL_META: Mutex<Option<String>> = Mutex::new(None);

struct InitState {
    payload: Payload,
    png_b64: String,
    meta: String,
}

/// 检测到的已安装应用信息（用于重新打开安装包时进入更新界面）
#[derive(Clone)]
struct InstalledInfo {
    dir: String,
    name: String,
    version: String,
}

static INSTALLED_STATE: Mutex<Option<InstalledInfo>> = Mutex::new(None);
/// 自动更新目标目录（由启动器以 --auto-update --dir=... 拉起时写入，用于自动开始更新）
static AUTO_UPDATE_DIR: Mutex<Option<String>> = Mutex::new(None);

const TH32CS_SNAPPROCESS: u32 = 0x00000002;
const PROCESS_TERMINATE: u32 = 0x0001;
const PROCESS_QUERY_LIMITED_INFORMATION: u32 = 0x1000;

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
}

fn normalize_path_text(p: &str) -> String {
    let mut s = p.trim().to_string();
    if let Some(rest) = s.strip_prefix("\\\\?\\") {
        s = rest.to_string();
    }
    s.replace('/', "\\").trim_end_matches('\\').to_lowercase()
}

/// 结束位于指定安装目录内的旧版本进程，确保更新时可以覆盖程序文件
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
        std::thread::sleep(std::time::Duration::from_millis(350));
    }
}

/// 安装唯一标识：优先使用应用包名，未填写时回退应用名称
fn install_identity(package_name: &str, app_name: &str) -> String {
    let pkg = package_name.trim();
    if pkg.is_empty() {
        app_name.trim().to_string()
    } else {
        pkg.to_lowercase()
    }
}

fn install_record_key(identity: &str) -> String {
    let key: String = identity
        .trim()
        .as_bytes()
        .iter()
        .map(|b| format!("{:02x}", b))
        .collect();
    if key.is_empty() { "default".to_string() } else { key }
}

fn install_record_path(package_name: &str, app_name: &str) -> PathBuf {
    let identity = install_identity(package_name, app_name);
    app_data_dir()
        .join("installs")
        .join(format!("{}.json", install_record_key(&identity)))
}

/// 记录当前应用已安装目录（按应用包名标识，供再次运行安装包时检测并进入更新界面）
fn write_install_record(dir: &Path, name: &str, package_name: &str, version: &str) {
    let name = if name.trim().is_empty() { "xbCode" } else { name.trim() };
    let package_name = package_name.trim().to_lowercase();
    let dir_text = dir.to_string_lossy().replace('\\', "/");
    let path = install_record_path(&package_name, name);
    if let Some(parent) = path.parent() {
        let _ = create_dir_all(parent);
    }
    let content = format!(
        "{{\"dir\":\"{}\",\"name\":\"{}\",\"package_name\":\"{}\",\"version\":\"{}\"}}",
        json_escape(&dir_text),
        json_escape(name),
        json_escape(&package_name),
        json_escape(version.trim())
    );
    let _ = fs::write(path, content);
}

/// 检测本机是否已安装当前应用：优先按应用包名读取安装记录，兼容旧版默认安装目录
fn detect_installed(meta_name: &str, meta_version: &str, meta_package: &str) -> Option<InstalledInfo> {
    let meta_package = meta_package.trim().to_lowercase();
    let mut candidates: Vec<(PathBuf, Option<String>, bool)> = Vec::new();
    let record_path = install_record_path(&meta_package, meta_name);
    if let Ok(raw) = fs::read_to_string(&record_path) {
        if let Some(dir) = json_field_string(&raw, "dir") {
            candidates.push((
                PathBuf::from(dir.replace('\\', "/")),
                json_field_string(&raw, "version"),
                true,
            ));
        }
    }
    candidates.push((PathBuf::from("C:/XbCodeApp/xbcode"), None, false));
    for (dir, record_version, from_record) in candidates {
        if !is_dir(&dir) || !file_exists(&dir.join("config.json")) || !file_exists(&dir.join("launcher.exe")) {
            continue;
        }
        let cfg = read_existing_app_config(&dir);
        let installed_name = cfg.app_name.trim().to_string();
        let installed_package = cfg.package_name.trim().to_lowercase();
        if !meta_package.is_empty() {
            // 按应用包名匹配：配置中已有包名时必须一致；旧配置无包名时仅信任安装记录命中的目录
            if !installed_package.is_empty() {
                if installed_package != meta_package {
                    continue;
                }
            } else if !from_record && (installed_name.is_empty() || !installed_name.eq_ignore_ascii_case(meta_name.trim())) {
                continue;
            }
        } else if installed_name.is_empty() || !installed_name.eq_ignore_ascii_case(meta_name.trim()) {
            continue;
        }
        let display_name = if installed_name.is_empty() {
            meta_name.trim().to_string()
        } else {
            installed_name
        };
        let version = if !cfg.app_version.trim().is_empty() {
            cfg.app_version.trim().to_string()
        } else {
            record_version.unwrap_or_else(|| meta_version.trim().to_string())
        };
        let dir_text = dir.to_string_lossy().replace('\\', "/");
        return Some(InstalledInfo {
            dir: dir_text,
            name: display_name,
            version,
        });
    }
    None
}

fn read_u64(buf: &[u8], off: usize) -> u64 {
    let mut arr = [0u8; 8];
    arr.copy_from_slice(&buf[off..off + 8]);
    u64::from_le_bytes(arr)
}

fn read_u32(buf: &[u8], off: usize) -> u32 {
    let mut arr = [0u8; 4];
    arr.copy_from_slice(&buf[off..off + 4]);
    u32::from_le_bytes(arr)
}

fn load_payload() -> Result<Payload, String> {
    let path = exe_path();
    let mut f = File::open(&path).map_err(|e| format!("无法读取安装程序：{}", e))?;
    let total = f.metadata().map_err(|e| e.to_string())?.len();
    if total < FOOTER_SIZE + TRAILER_SIZE {
        return Err("安装包数据不完整".into());
    }
    f.seek(SeekFrom::End(-(TRAILER_SIZE as i64))).map_err(|e| e.to_string())?;
    let mut trailer = [0u8; 16];
    f.read_exact(&mut trailer).map_err(|e| e.to_string())?;
    if &trailer[8..16] != FOOTER_MAGIC {
        return Err("安装包缺少内嵌载荷标识".into());
    }
    let footer_off = u64::from_le_bytes(trailer[0..8].try_into().unwrap());
    if footer_off < 128 || footer_off + FOOTER_SIZE > total {
        return Err("安装包尾部结构损坏".into());
    }
    f.seek(SeekFrom::Start(footer_off)).map_err(|e| e.to_string())?;
    let mut buf = [0u8; 144];
    f.read_exact(&mut buf).map_err(|e| e.to_string())?;
    if &buf[0..8] != FOOTER_MAGIC {
        return Err("安装包载荷标识校验失败".into());
    }
    let payload = Payload {
        xbcode_off: read_u64(&buf, 8),
        xbcode_len: read_u64(&buf, 16),
        xbcode_crc: read_u32(&buf, 24),
        launcher_off: read_u64(&buf, 28),
        launcher_len: read_u64(&buf, 36),
        launcher_crc: read_u32(&buf, 44),
        loader_off: read_u64(&buf, 48),
        loader_len: read_u64(&buf, 56),
        loader_crc: read_u32(&buf, 64),
        ico_off: read_u64(&buf, 68),
        ico_len: read_u64(&buf, 76),
        png_off: read_u64(&buf, 84),
        png_len: read_u64(&buf, 92),
        meta_off: read_u64(&buf, 100),
        meta_len: read_u64(&buf, 108),
        footer_off: read_u64(&buf, 116),
        uninstall_off: read_u64(&buf, 124),
        uninstall_len: read_u64(&buf, 132),
        uninstall_crc: read_u32(&buf, 140),
    };
    if payload.xbcode_len == 0 || payload.xbcode_off + payload.xbcode_len > total {
        return Err("安装载荷长度异常".into());
    }
    Ok(payload)
}

fn read_range(path: &Path, off: u64, len: u64) -> Result<Vec<u8>, String> {
    if len > 32 * 1024 * 1024 {
        return Err("读取载荷超出大小限制".into());
    }
    let mut f = File::open(path).map_err(|e| e.to_string())?;
    f.seek(SeekFrom::Start(off)).map_err(|e| e.to_string())?;
    let mut buf = vec![0u8; len as usize];
    f.read_exact(&mut buf).map_err(|e| e.to_string())?;
    Ok(buf)
}

fn crc32_update(crc: u32, data: &[u8]) -> u32 {
    static mut TABLE: [u32; 256] = [0; 256];
    static INIT: std::sync::Once = std::sync::Once::new();
    unsafe {
        INIT.call_once(|| {
            for i in 0..256u32 {
                let mut c = i;
                for _ in 0..8 {
                    c = if c & 1 != 0 { 0xEDB88320 ^ (c >> 1) } else { c >> 1 };
                }
                TABLE[i as usize] = c;
            }
        });
        let table = &*std::ptr::addr_of!(TABLE);
        let mut c = crc ^ 0xFFFFFFFF;
        for b in data {
            c = table[((c ^ (*b as u32)) & 0xFF) as usize] ^ (c >> 8);
        }
        c ^ 0xFFFFFFFF
    }
}

fn send_ui(json: String) {
    if let Ok(mut q) = UI_QUEUE.lock() {
        q.push_back(json);
    }
    let hwnd = HWND_STATE.load(Ordering::SeqCst) as HWND;
    if !hwnd.is_null() {
        unsafe {
            PostMessageW(hwnd, WM_UI_EVENT, 0, 0);
        }
    }
}

fn dismiss_ui() {
    let hwnd = HWND_STATE.load(Ordering::SeqCst) as HWND;
    if !hwnd.is_null() {
        unsafe {
            PostMessageW(hwnd, WM_CLOSE, 0, 0);
        }
    }
}

fn json_field_string(json: &str, key: &str) -> Option<String> {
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

fn json_field_u32(json: &str, key: &str) -> Option<u32> {
    let pat = format!("\"{}\":", key);
    let idx = json.find(&pat)?;
    let rest = json[idx + pat.len()..].trim_start();
    let digits: String = rest.chars().take_while(|c| c.is_ascii_digit()).collect();
    digits.parse::<u32>().ok()
}

fn json_field_bool(json: &str, key: &str) -> Option<bool> {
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

fn sanitize_app_name(raw: &str) -> String {
    let cleaned: String = raw
        .chars()
        .map(|c| if c.is_control() || c.is_whitespace() { ' ' } else { c })
        .collect();
    let cleaned = cleaned.split_whitespace().collect::<Vec<_>>().join(" ");
    if cleaned.is_empty() {
        "xbCode".to_string()
    } else {
        cleaned.chars().take(50).collect()
    }
}

fn app_name() -> String {
    let v = APP_NAME.lock().map(|g| g.clone()).unwrap_or_default();
    let v = v.trim().to_string();
    if v.is_empty() { "xbCode".to_string() } else { v }
}

fn package_name() -> String {
    PACKAGE_NAME
        .lock()
        .map(|g| g.trim().to_lowercase())
        .unwrap_or_default()
}

fn sanitize_version(raw: &str) -> String {
    let cleaned: String = raw
        .trim()
        .trim_start_matches(['v', 'V'])
        .chars()
        .filter(|c| !c.is_control() && !c.is_whitespace())
        .collect();
    cleaned.chars().take(32).collect()
}

fn app_version() -> String {
    APP_VERSION.lock().map(|g| g.trim().to_string()).unwrap_or_default()
}

fn is_web_mode() -> bool {
    APP_MODE.lock().map(|g| g.trim() == "web").unwrap_or(false)
}

fn app_data_dir() -> PathBuf {
    if let Ok(p) = std::env::var("LOCALAPPDATA") {
        if !p.trim().is_empty() {
            return PathBuf::from(p).join("XbCodeSetup");
        }
    }
    std::env::temp_dir().join("XbCodeSetup")
}

fn normalize_dir(input: &str) -> Result<String, String> {
    // 统一使用正斜杠 /；此处传入即为最终安装目录（不在后端追加 xbcode，子目录由安装界面选择目录时自动补全、允许用户修改）
    let mut s = input.trim().replace('\\', "/");
    while s.contains("//") {
        s = s.replace("//", "/");
    }
    while s.len() > 3 && s.ends_with('/') {
        s.pop();
    }
    if s.is_empty() {
        return Err("请填写安装目录".into());
    }
    let bytes = s.as_bytes();
    if bytes.len() < 3 || !bytes[0].is_ascii_alphabetic() || bytes[1] != b':' || bytes[2] != b'/' {
        return Err("请输入带盘符的绝对路径，如 D:/test-install/xbcode".into());
    }
    if !s.is_ascii() {
        return Err("安装目录不能包含中文或特殊字符".into());
    }
    if s.chars().any(|c| c.is_whitespace()) {
        return Err("安装目录不能包含空格".into());
    }
    for ch in s.chars() {
        if !(ch.is_ascii_alphanumeric() || matches!(ch, ':' | '/' | '.' | '-' | '_')) {
            return Err("安装目录只能包含字母、数字、点、横线和下划线".into());
        }
    }
    for seg in s.split('/').skip(1) {
        if seg == ".." {
            return Err("安装目录不能包含 .. 路径片段".into());
        }
    }
    Ok(s)
}

fn dir_is_non_empty(path: &Path) -> bool {
    if !is_dir(path) {
        return false;
    }
    fs::read_dir(path).map(|mut it| it.next().is_some()).unwrap_or(false)
}

struct InstallRequest {
    dir: String,
    db_type: String,
    sqlite_path: String,
    prefix: String,
    db_host: String,
    db_port: String,
    db_name: String,
    db_user: String,
    db_pass: String,
    redis_enabled: bool,
    redis_host: String,
    redis_port: String,
    redis_pass: String,
    redis_prefix: String,
    web_name: String,
    web_url: String,
    admin_user: String,
    admin_pass: String,
    force: bool,
}

impl InstallRequest {
    fn from_parts(parts: &[&str]) -> Result<Self, String> {
        let get = |i: usize| parts.get(i).map(|s| s.to_string()).unwrap_or_default();
        let dir = normalize_dir(&get(1))?;
        let db_type = get(2).to_lowercase();
        let db_type = if db_type == "mysql" { "mysql".to_string() } else { "sqlite".to_string() };
        let sqlite_path = get(3);
        let prefix = if get(4).trim().is_empty() { "xb_".to_string() } else { get(4).trim().to_string() };
        if prefix.contains(|c: char| c.is_whitespace() || c == '\n') {
            return Err("数据表前缀不能包含空白字符".into());
        }
        let req = Self {
            dir,
            db_type: db_type.clone(),
            sqlite_path: sqlite_path.clone(),
            prefix,
            db_host: get(5).trim().to_string(),
            db_port: get(6).trim().to_string(),
            db_name: get(7).trim().to_string(),
            db_user: get(8).trim().to_string(),
            db_pass: get(9),
            redis_enabled: get(10) == "1",
            redis_host: get(11).trim().to_string(),
            redis_port: get(12).trim().to_string(),
            redis_pass: get(13),
            redis_prefix: if get(14).trim().is_empty() { "xb_".to_string() } else { get(14).trim().to_string() },
            web_name: get(15).trim().to_string(),
            web_url: get(16).trim().to_string(),
            admin_user: get(17).trim().to_string(),
            admin_pass: get(18),
            force: get(19) == "1",
        };
        // 网页应用模式无需数据库 / 站点数据，仅校验管理员账号密码（用于安装后自动登录）
        if is_web_mode() {
            if req.admin_user.chars().count() < 5 {
                return Err("管理员账号长度不能小于 5 位".into());
            }
            let pass_len = req.admin_pass.chars().count();
            if !(6..=20).contains(&pass_len) {
                return Err("管理员密码长度需在 6-20 位之间".into());
            }
            return Ok(req);
        }
        if req.db_type == "sqlite" {
            if req.sqlite_path.trim().is_empty() {
                return Err("请输入 SQLite 数据库文件路径".into());
            }
            if req.sqlite_path == ":memory:" {
                return Err("SQLite 不支持使用 :memory: 内存库".into());
            }
            if !req.sqlite_path.is_ascii() {
                return Err("SQLite 数据库路径仅支持 ASCII 字符".into());
            }
            if req.sqlite_path.chars().any(|c| c.is_whitespace()) {
                return Err("SQLite 数据库路径不能包含空格".into());
            }
        } else {
            if req.db_host.is_empty() {
                return Err("请输入数据库主机地址".into());
            }
            match req.db_port.parse::<u32>() {
                Ok(p) if (1..=65535).contains(&p) => {}
                _ => return Err("数据库端口必须是 1-65535 的数字".into()),
            }
            if req.db_name.is_empty() {
                return Err("请输入数据库名称".into());
            }
            if req.db_user.is_empty() {
                return Err("请输入数据库用户名".into());
            }
            if req.db_pass.is_empty() {
                return Err("请输入数据库密码".into());
            }
        }
        if req.redis_enabled {
            if req.redis_host.is_empty() {
                return Err("请输入 Redis 主机地址".into());
            }
            match req.redis_port.parse::<u32>() {
                Ok(p) if (1..=65535).contains(&p) => {}
                _ => return Err("Redis 端口必须是 1-65535 的数字".into()),
            }
            if req.redis_prefix.is_empty() {
                return Err("Redis 前缀不能为空".into());
            }
        }
        if req.web_name.is_empty() {
            return Err("请输入站点名称".into());
        }
        if !(req.web_url.starts_with("http://") || req.web_url.starts_with("https://")) {
            return Err("站点域名需以 http:// 或 https:// 开头".into());
        }
        if req.admin_user.chars().count() < 5 {
            return Err("管理员账号长度不能小于 5 位".into());
        }
        let pass_len = req.admin_pass.chars().count();
        if !(6..=20).contains(&pass_len) {
            return Err("管理员密码长度需在 6-20 位之间".into());
        }
        Ok(req)
    }

    fn config_json(&self) -> String {
        let mut sqlite_db = self.sqlite_path.clone();
        if self.db_type == "sqlite" {
            // 目录形式转成目录下的 xbcode.sqlite
            let trimmed = sqlite_db.trim();
            let is_dir_like = trimmed.ends_with('/')
                || trimmed.ends_with('\\')
                || !trimmed.rsplit(['/', '\\']).next().unwrap_or("").contains('.');
            if is_dir_like {
                sqlite_db = format!("{}/xbcode.sqlite", trimmed.trim_end_matches(['/', '\\']));
            }
        }
        let mut s = String::new();
        s.push_str("{\"database\":{");
        s.push_str(&format!("\"type\":\"{}\",", json_escape(&self.db_type)));
        s.push_str(&format!("\"host\":\"{}\",", json_escape(&self.db_host)));
        s.push_str(&format!("\"port\":\"{}\",", json_escape(&self.db_port)));
        if self.db_type == "sqlite" {
            s.push_str(&format!("\"database\":\"{}\",", json_escape(&sqlite_db)));
            s.push_str("\"username\":\"\",\"password\":\"\",");
        } else {
            s.push_str(&format!("\"database\":\"{}\",", json_escape(&self.db_name)));
            s.push_str(&format!("\"username\":\"{}\",", json_escape(&self.db_user)));
            s.push_str(&format!("\"password\":\"{}\",", json_escape(&self.db_pass)));
        }
        s.push_str(&format!("\"prefix\":\"{}\"}},", json_escape(&self.prefix)));
        s.push_str("\"redis\":{");
        if self.redis_enabled {
            s.push_str("\"enabled\":\"20\",");
            s.push_str(&format!("\"host\":\"{}\",", json_escape(&self.redis_host)));
            s.push_str(&format!("\"port\":\"{}\",", json_escape(&self.redis_port)));
            s.push_str(&format!("\"password\":\"{}\",", json_escape(&self.redis_pass)));
            s.push_str(&format!("\"prefix\":\"{}\"", json_escape(&self.redis_prefix)));
        } else {
            s.push_str("\"enabled\":\"10\"");
        }
        s.push_str("},\"site\":{");
        s.push_str(&format!("\"web_name\":\"{}\",", json_escape(&self.web_name)));
        s.push_str(&format!("\"web_url\":\"{}\",", json_escape(&self.web_url)));
        s.push_str(&format!("\"username\":\"{}\",", json_escape(&self.admin_user)));
        s.push_str(&format!("\"password\":\"{}\"", json_escape(&self.admin_pass)));
        s.push_str("}}");
        s
    }
}

fn extract_streaming(
    src_path: &Path,
    off: u64,
    len: u64,
    expected_crc: u32,
    target: &Path,
    mut on_progress: impl FnMut(u64),
) -> Result<(), String> {
    let mut src = File::open(src_path).map_err(|e| format!("无法打开安装包：{}", e))?;
    src.seek(SeekFrom::Start(off)).map_err(|e| e.to_string())?;
    if let Some(parent) = target.parent() {
        create_dir_all(parent)?;
    }
    let tmp = target.with_extension(format!(
        "{}.tmp",
        target.extension().and_then(|s| s.to_str()).unwrap_or("bin")
    ));
    // 先清理可能残留的临时文件
    let _ = fs::remove_file(&tmp);
    let mut out = File::create(&tmp).map_err(|e| format!("无法创建目标文件 {}：{}", tmp.display(), e))?;
    let mut remaining = len;
    let mut crc: u32 = 0;
    let mut written: u64 = 0;
    let mut buf = vec![0u8; 512 * 1024];
    while remaining > 0 {
        let want = remaining.min(buf.len() as u64) as usize;
        src.read_exact(&mut buf[..want]).map_err(|e| format!("读取安装载荷失败：{}", e))?;
        crc = crc32_update(crc, &buf[..want]);
        out.write_all(&buf[..want]).map_err(|e| format!("写入程序文件失败：{}", e))?;
        remaining -= want as u64;
        written += want as u64;
        on_progress(written);
    }
    drop(out);
    if crc != expected_crc {
        let _ = fs::remove_file(&tmp);
        return Err("安装包数据校验失败（CRC32 不匹配）".into());
    }
    if !move_replace(&tmp, target) {
        let _ = fs::remove_file(&tmp);
        return Err(format!(
            "无法覆盖已存在的 {}，请先停止 xbCode 服务后再重试",
            target.file_name().and_then(|s| s.to_str()).unwrap_or("程序文件")
        ));
    }
    Ok(())
}

fn extract_small(src_path: &Path, off: u64, len: u64, target: &Path) -> Result<(), String> {
    let data = read_range(src_path, off, len)?;
    if let Some(parent) = target.parent() {
        create_dir_all(parent)?;
    }
    let tmp = target.with_extension("tmp");
    let _ = fs::remove_file(&tmp);
    fs::write(&tmp, &data).map_err(|e| format!("写入文件失败：{}", e))?;
    if !move_replace(&tmp, target) {
        let _ = fs::remove_file(&tmp);
        return Err(format!("无法覆盖已存在的 {}", target.display()));
    }
    Ok(())
}

/// 带重试的载荷释放：自动更新时旧进程退出需要一点时间，目标文件被占用时稍后重试
fn extract_retry(
    src_path: &Path,
    off: u64,
    len: u64,
    crc: u32,
    target: &Path,
    attempts: u32,
) -> Result<(), String> {
    let mut last = String::new();
    for _ in 0..attempts {
        match extract_streaming(src_path, off, len, crc, target, |_| {}) {
            Ok(()) => return Ok(()),
            Err(e) => {
                last = e;
                std::thread::sleep(std::time::Duration::from_millis(350));
            }
        }
    }
    Err(last)
}

/// 带重试的小文件释放（图标等）
fn extract_small_retry(src_path: &Path, off: u64, len: u64, target: &Path, attempts: u32) -> Result<(), String> {
    let mut last = String::new();
    for _ in 0..attempts {
        match extract_small(src_path, off, len, target) {
            Ok(()) => return Ok(()),
            Err(e) => {
                last = e;
                std::thread::sleep(std::time::Duration::from_millis(350));
            }
        }
    }
    Err(last)
}

/// 安装目录统一配置文件模型（原 app-name / app-version / auto-login / desktop-settings / update-base 等 txt 合并）
#[derive(Clone)]
struct AppConfig {
    app_name: String,
    package_name: String,
    app_version: String,
    update_base_url: String,
    about_name: String,
    about_url: String,
    username: String,
    password: String,
    autologin: bool,
    notify_windows: bool,
    autoupdate: bool,
    update_interval: u32,
    theme: String,
}

impl AppConfig {
    fn defaults() -> Self {
        Self {
            app_name: String::new(),
            package_name: String::new(),
            app_version: String::new(),
            update_base_url: String::new(),
            about_name: String::new(),
            about_url: String::new(),
            username: String::new(),
            password: String::new(),
            autologin: true,
            // Windows 系统通知默认开启（与软件内通知并行）
            notify_windows: true,
            autoupdate: true,
            update_interval: 10,
            theme: "#0f6ad6".to_string(),
        }
    }
}

fn config_file(dir: &Path) -> PathBuf {
    dir.join("config.json")
}

/// 读取安装目录已有配置 config.json
fn read_existing_app_config(dir: &Path) -> AppConfig {
    let mut cfg = AppConfig::defaults();
    if let Ok(raw) = fs::read_to_string(config_file(dir)) {
        if let Some(v) = json_field_string(&raw, "app_name") {
            cfg.app_name = v;
        }
        if let Some(v) = json_field_string(&raw, "package_name") {
            cfg.package_name = v.trim().to_lowercase();
        }
        if let Some(v) = json_field_string(&raw, "app_version") {
            cfg.app_version = v;
        }
        if let Some(v) = json_field_string(&raw, "update_base_url") {
            cfg.update_base_url = v;
        }
        if let Some(v) = json_field_string(&raw, "about_name") {
            cfg.about_name = v;
        }
        if let Some(v) = json_field_string(&raw, "about_url") {
            cfg.about_url = v;
        }
        if let Some(v) = json_field_string(&raw, "username") {
            // 账号密码在 config.json 中以密文保存，读取时解密（兼容旧版明文）
            cfg.username = win::decrypt_secret(v.trim());
        }
        if let Some(v) = json_field_string(&raw, "password") {
            cfg.password = win::decrypt_secret(&v);
        }
        if let Some(v) = json_field_bool(&raw, "autologin") {
            cfg.autologin = v;
        }
        if let Some(v) = json_field_bool(&raw, "notify_windows") {
            cfg.notify_windows = v;
        } else if let Some(v) = json_field_string(&raw, "notify") {
            // 兼容旧版 config.json 的 notify 字符串字段
            cfg.notify_windows = v == "windows";
        }
        if let Some(v) = json_field_bool(&raw, "autoupdate") {
            cfg.autoupdate = v;
        }
        if let Some(v) = json_field_u32(&raw, "update_interval") {
            cfg.update_interval = match v {
                1 | 10 | 30 | 60 | 360 | 720 | 1440 | 10080 => v,
                _ => 10,
            };
        }
        if let Some(v) = json_field_string(&raw, "theme") {
            let t = v.trim();
            if t.starts_with('#') && t.len() == 7 {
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
    let enc_user = win::encrypt_secret(cfg.username.trim());
    let enc_pass = win::encrypt_secret(&cfg.password);
    let content = format!(
        "{{\n  \"app_name\":\"{}\",\n  \"package_name\":\"{}\",\n  \"app_version\":\"{}\",\n  \"update_base_url\":\"{}\",\n  \"about_name\":\"{}\",\n  \"about_url\":\"{}\",\n  \"auto_login\":{{\n    \"username\":\"{}\",\n    \"password\":\"{}\"\n  }},\n  \"desktop_settings\":{{\n    \"autologin\":{},\n    \"notify_windows\":{},\n    \"autoupdate\":{},\n    \"update_interval\":{},\n    \"theme\":\"{}\"\n  }}\n}}\n",
        json_escape(cfg.app_name.trim()),
        json_escape(cfg.package_name.trim()),
        json_escape(cfg.app_version.trim()),
        json_escape(cfg.update_base_url.trim()),
        json_escape(cfg.about_name.trim()),
        json_escape(cfg.about_url.trim()),
        json_escape(&enc_user),
        json_escape(&enc_pass),
        if cfg.autologin { "true" } else { "false" },
        if cfg.notify_windows { "true" } else { "false" },
        if cfg.autoupdate { "true" } else { "false" },
        cfg.update_interval,
        json_escape(cfg.theme.trim())
    );
    let _ = fs::write(config_file(dir), content);
}

/// 将打包时固化的元信息（应用名称、版本号、更新地址、版权信息）写入统一配置
fn apply_meta_to_config(cfg: &mut AppConfig) {
    cfg.app_name = app_name();
    let pkg = package_name();
    if !pkg.is_empty() {
        cfg.package_name = pkg;
    }
    cfg.app_version = app_version();
    if let Some(v) = UPDATE_BASE_META.lock().ok().and_then(|g| g.clone()) {
        cfg.update_base_url = v.trim().to_string();
    }
    if let Some(v) = ABOUT_NAME_META.lock().ok().and_then(|g| g.clone()) {
        cfg.about_name = v.trim().to_string();
    }
    if let Some(v) = ABOUT_URL_META.lock().ok().and_then(|g| g.clone()) {
        cfg.about_url = v.trim().to_string();
    }
    // 打包时未配置在线更新地址：自动更新默认关闭
    if cfg.update_base_url.trim().is_empty() {
        cfg.autoupdate = false;
    }
}

/// 以新进程方式启动指定可执行文件（自动更新完成后启动新版启动器）
fn launch_exe_detached(exe: &Path, cwd: &Path) {
    let exe_str = exe.to_string_lossy().to_string();
    let app_w = wide(&exe_str);
    let cmd = format!("\"{}\"", exe_str);
    let mut cmd_w = cmd.encode_utf16().chain(std::iter::once(0)).collect::<Vec<u16>>();
    let cwd_w = wide(&cwd.to_string_lossy());
    let mut si: STARTUPINFOW = unsafe { std::mem::zeroed() };
    si.cb = std::mem::size_of::<STARTUPINFOW>() as u32;
    let mut pi: PROCESS_INFORMATION = unsafe { std::mem::zeroed() };
    let ok = unsafe {
        CreateProcessW(
            app_w.as_ptr(),
            cmd_w.as_mut_ptr(),
            null_mut(),
            null_mut(),
            0,
            0,
            null_mut(),
            cwd_w.as_ptr(),
            &mut si,
            &mut pi,
        )
    };
    if ok != 0 {
        unsafe {
            CloseHandle(pi.hThread);
            CloseHandle(pi.hProcess);
        }
    } else {
        debug_log("[installer] failed to launch updated launcher");
    }
}

/// 自动更新静默模式：不显示安装界面，仅将新版本程序文件覆盖到现有安装目录并重启启动器
fn run_silent_update(payload: &Payload, self_path: &Path, dir: &Path) {
    debug_log(&format!("[installer] silent update -> {}", dir.display()));
    if !is_dir(dir) {
        debug_log("[installer] silent update target dir not found");
        return;
    }
    let web_mode = is_web_mode();
    let mut failed: Option<String> = None;
    // 记录更新前的快捷方式图标，用于判断本次更新图标是否变化
    let old_icon_for_shortcut = fs::read(dir.join("logo.ico")).ok();

    // 主程序文件：本地项目为 xbcode.exe，网页应用为带元信息的 launcher.exe
    let (main_name, main_off, main_len, main_crc) = if web_mode {
        ("launcher.exe", payload.xbcode_off, payload.xbcode_len, payload.xbcode_crc)
    } else {
        ("xbcode.exe", payload.xbcode_off, payload.xbcode_len, payload.xbcode_crc)
    };
    if let Err(e) = extract_retry(self_path, main_off, main_len, main_crc, &dir.join(main_name), 60) {
        failed = Some(format!("释放 {} 失败：{}", main_name, e));
    }
    if failed.is_none() && !web_mode {
        if let Err(e) = extract_retry(
            self_path,
            payload.launcher_off,
            payload.launcher_len,
            payload.launcher_crc,
            &dir.join("launcher.exe"),
            60,
        ) {
            failed = Some(format!("释放 launcher.exe 失败：{}", e));
        }
    }
    if failed.is_none() {
        if let Err(e) = extract_retry(
            self_path,
            payload.loader_off,
            payload.loader_len,
            payload.loader_crc,
            &dir.join("WebView2Loader.dll"),
            30,
        ) {
            failed = Some(format!("释放 WebView2Loader.dll 失败：{}", e));
        }
    }
    if failed.is_none() && payload.uninstall_len > 0 {
        if let Err(e) = extract_retry(
            self_path,
            payload.uninstall_off,
            payload.uninstall_len,
            payload.uninstall_crc,
            &dir.join("uninstall.exe"),
            30,
        ) {
            failed = Some(format!("释放 uninstall.exe 失败：{}", e));
        }
    }
    if failed.is_none() && payload.ico_len > 0 {
        if let Err(e) = extract_small_retry(self_path, payload.ico_off, payload.ico_len, &dir.join("logo.ico"), 10) {
            failed = Some(format!("释放 logo.ico 失败：{}", e));
        }
    }
    if failed.is_none() && payload.png_len > 0 {
        if let Err(e) = extract_small_retry(self_path, payload.png_off, payload.png_len, &dir.join("logo.png"), 10) {
            failed = Some(format!("释放 logo.png 失败：{}", e));
        }
    }
    if let Some(msg) = failed {
        debug_log(&format!("[installer] silent update failed: {}", msg));
        unsafe {
            show_message_box(&format!("自动更新失败：{}", msg), "自动更新", MB_OK | MB_ICONERROR);
        }
        return;
    }
    // 合并更新元信息到统一配置（保留原自动登录账号与桌面设置）
    let mut cfg = read_existing_app_config(dir);
    let old_name = cfg.app_name.trim().to_string();
    apply_meta_to_config(&mut cfg);
    write_app_config(dir, &cfg);
    write_install_record(dir, &cfg.app_name, &cfg.package_name, &cfg.app_version);
    // 应用名称或图标变化时同步替换快捷方式；名称变化时删除旧名称快捷方式且不保留旧图标
    let new_name = cfg.app_name.trim().to_string();
    let name_changed = old_name != new_name;
    let icon_changed = payload.ico_len > 0 && fs::read(dir.join("logo.ico")).ok() != old_icon_for_shortcut;
    if name_changed || icon_changed {
        if name_changed {
            remove_app_shortcuts(&old_name);
        }
        let dir_s = dir.to_string_lossy().replace('\\', "/");
        create_app_shortcuts(&dir_s, &dir.join("logo.ico"));
    }
    // 旧启动器已释放 launcher.exe 占用（覆盖成功说明其已退出），启动新版启动器
    launch_exe_detached(&dir.join("launcher.exe"), dir);
    debug_log("[installer] silent update done");
}

/// 手动更新：重新运行安装包并检测到已安装后，覆盖写入新版本程序文件并保留现有数据与配置
fn run_manual_update(dir_str: String) {
    let result = std::panic::catch_unwind(std::panic::AssertUnwindSafe(|| manual_update_inner(&dir_str)));
    if result.is_err() {
        send_ui(format!(
            "{{\"event\":\"error\",\"message\":\"{}\"}}",
            json_escape("更新过程发生内部错误")
        ));
    }
}

fn manual_update_inner(dir_str: &str) {
    let web_mode = is_web_mode();
    let self_path = exe_path();
    let init_guard = INIT_STATE.lock().unwrap();
    let payload = match init_guard.as_ref() {
        Some(s) => s.payload,
        None => {
            drop(init_guard);
            send_ui(format!(
                "{{\"event\":\"error\",\"message\":\"{}\"}}",
                json_escape("安装程序未就绪")
            ));
            return;
        }
    };
    drop(init_guard);
    let dir = PathBuf::from(dir_str);
    if !is_dir(&dir) || !file_exists(&dir.join("config.json")) || !file_exists(&dir.join("launcher.exe")) {
        send_ui(format!(
            "{{\"event\":\"error\",\"message\":\"{}\"}}",
            json_escape("未找到已安装的应用程序，请确认安装目录未被移动或卸载")
        ));
        return;
    }
    let log = |text: String, percent: u32| {
        send_ui(format!(
            "{{\"event\":\"log\",\"text\":\"{}\",\"percent\":{}}}",
            json_escape(&text),
            percent
        ));
    };
    // 记录更新前的快捷方式图标，用于判断本次更新图标是否变化
    let old_icon_for_shortcut = fs::read(dir.join("logo.ico")).ok();
    log("正在停止已运行的程序...".into(), 3);
    kill_processes_in_dir(&dir);

    let (main_name, main_off, main_len, main_crc) = if web_mode {
        ("launcher.exe", payload.xbcode_off, payload.xbcode_len, payload.xbcode_crc)
    } else {
        ("xbcode.exe", payload.xbcode_off, payload.xbcode_len, payload.xbcode_crc)
    };
    log(format!("正在更新程序文件 {} ...", main_name), 5);
    if let Err(e) = extract_retry(&self_path, main_off, main_len, main_crc, &dir.join(main_name), 40) {
        send_ui(format!(
            "{{\"event\":\"error\",\"message\":\"{}\"}}",
            json_escape(&format!("更新 {} 失败：{}", main_name, e))
        ));
        return;
    }
    if !web_mode {
        if let Err(e) = extract_retry(
            &self_path,
            payload.launcher_off,
            payload.launcher_len,
            payload.launcher_crc,
            &dir.join("launcher.exe"),
            40,
        ) {
            send_ui(format!(
                "{{\"event\":\"error\",\"message\":\"{}\"}}",
                json_escape(&format!("更新 launcher.exe 失败：{}", e))
            ));
            return;
        }
    }
    log("正在更新运行环境与卸载程序...".into(), 55);
    if let Err(e) = extract_retry(
        &self_path,
        payload.loader_off,
        payload.loader_len,
        payload.loader_crc,
        &dir.join("WebView2Loader.dll"),
        20,
    ) {
        send_ui(format!(
            "{{\"event\":\"error\",\"message\":\"{}\"}}",
            json_escape(&format!("更新 WebView2Loader.dll 失败：{}", e))
        ));
        return;
    }
    if payload.uninstall_len > 0 {
        if let Err(e) = extract_retry(
            &self_path,
            payload.uninstall_off,
            payload.uninstall_len,
            payload.uninstall_crc,
            &dir.join("uninstall.exe"),
            20,
        ) {
            send_ui(format!(
                "{{\"event\":\"error\",\"message\":\"{}\"}}",
                json_escape(&format!("更新 uninstall.exe 失败：{}", e))
            ));
            return;
        }
    }
    if payload.ico_len > 0 {
        if let Err(e) = extract_small_retry(&self_path, payload.ico_off, payload.ico_len, &dir.join("logo.ico"), 10) {
            send_ui(format!(
                "{{\"event\":\"error\",\"message\":\"{}\"}}",
                json_escape(&format!("更新 logo.ico 失败：{}", e))
            ));
            return;
        }
    }
    if payload.png_len > 0 {
        if let Err(e) = extract_small_retry(&self_path, payload.png_off, payload.png_len, &dir.join("logo.png"), 10) {
            send_ui(format!(
                "{{\"event\":\"error\",\"message\":\"{}\"}}",
                json_escape(&format!("更新 logo.png 失败：{}", e))
            ));
            return;
        }
    }
    log("正在写入版本与配置信息...".into(), 80);
    let mut cfg = read_existing_app_config(&dir);
    let old_name = cfg.app_name.trim().to_string();
    apply_meta_to_config(&mut cfg);
    write_app_config(&dir, &cfg);
    write_install_record(&dir, &cfg.app_name, &cfg.package_name, &cfg.app_version);
    // 应用名称或图标变化时同步替换快捷方式；名称变化时删除旧名称快捷方式且不保留旧图标
    let new_name = cfg.app_name.trim().to_string();
    let name_changed = old_name != new_name;
    let icon_changed = payload.ico_len > 0 && fs::read(dir.join("logo.ico")).ok() != old_icon_for_shortcut;
    if name_changed || icon_changed {
        log("正在更新快捷方式...".into(), 90);
        if name_changed {
            remove_app_shortcuts(&old_name);
        }
        let dir_s = dir.to_string_lossy().replace('\\', "/");
        create_app_shortcuts(&dir_s, &dir.join("logo.ico"));
    }
    log("更新完成".into(), 96);
    let dir_text = dir.to_string_lossy().replace('\\', "/");
    send_ui(format!(
        "{{\"event\":\"done\",\"ok\":true,\"port\":0,\"adminUrl\":\"\",\"dir\":\"{}\",\"message\":\"{}\"}}",
        json_escape(&dir_text),
        json_escape("更新完成")
    ));
}

fn write_auto_login(dir: &Path, user: &str, pass: &str) {
    let user = user.trim().replace(['\r', '\n'], "");
    let pass = pass.replace(['\r', '\n'], "");
    if user.is_empty() {
        return;
    }
    let mut cfg = read_existing_app_config(dir);
    cfg.username = user;
    cfg.password = pass;
    write_app_config(dir, &cfg);
}

fn create_app_shortcuts(dir: &str, ico_target: &Path) {
    let dir_slashes = dir.trim_end_matches('/').to_string();
    let launcher_slashes = format!("{}/launcher.exe", dir_slashes);
    let icon_slashes = if file_exists(ico_target) {
        format!("{}/logo.ico", dir_slashes)
    } else {
        launcher_slashes.clone()
    };
    // 桌面与开始菜单快捷方式统一使用应用名称本身，不追加任何尾缀
    let shortcut_label = app_name();
    let shortcut_safe = shortcut_label_safe(&shortcut_label);
    create_shortcuts(
        Path::new(&launcher_slashes),
        Path::new(&dir_slashes),
        Path::new(&icon_slashes),
        &shortcut_label,
        &shortcut_safe,
    );
}

/// 快捷方式名称安全化（与应用名称转快捷方式文件名的规则保持一致）
fn shortcut_label_safe(label: &str) -> String {
    let text: String = label
        .trim()
        .chars()
        .map(|c| if c == (92u8 as char) || c == '"' || "/*?<>|".contains(c) { ' ' } else { c })
        .collect();
    text.split_whitespace().collect::<Vec<_>>().join(" ")
}

/// 删除旧应用名称对应的桌面与开始菜单快捷方式（应用改名更新时清理旧快捷方式图标）
fn remove_app_shortcuts(old_name: &str) {
    let label = old_name.trim();
    if label.is_empty() {
        return;
    }
    let safe = shortcut_label_safe(label);
    let mut names = Vec::new();
    if !safe.is_empty() {
        names.push(format!("{}.lnk", safe));
    }
    if label != safe && !label.is_empty() {
        names.push(format!("{}.lnk", label));
    }
    if names.is_empty() {
        return;
    }
    win::remove_shortcuts(&names);
}

fn run_install(req: InstallRequest) {
    let result = std::panic::catch_unwind(std::panic::AssertUnwindSafe(|| install_inner(&req)));
    if let Err(_) = result {
        send_ui(format!(
            "{{\"event\":\"error\",\"message\":\"{}\"}}",
            json_escape("安装过程发生内部错误")
        ));
    }
}

fn install_inner(req: &InstallRequest) {
    let web_mode = is_web_mode();
    let self_path = exe_path();
    let init_guard = INIT_STATE.lock().unwrap();
    let payload = match init_guard.as_ref() {
        Some(s) => s.payload,
        None => {
            drop(init_guard);
            send_ui("{\"event\":\"error\",\"message\":\"安装程序未就绪\"}".into());
            return;
        }
    };
    drop(init_guard);
    if !web_mode && payload.xbcode_len < 1024 * 1024 {
        send_ui(format!(
            "{{\"event\":\"error\",\"message\":\"{}\"}}",
            json_escape("服务端安装载荷长度异常")
        ));
        return;
    }

    let log = |text: String, percent: u32| {
        send_ui(format!(
            "{{\"event\":\"log\",\"text\":\"{}\",\"percent\":{}}}",
            json_escape(&text),
            percent
        ));
    };

    let dir = PathBuf::from(&req.dir);
    if file_exists(&dir) && !is_dir(&dir) {
        send_ui(format!(
            "{{\"event\":\"error\",\"message\":\"{}\"}}",
            json_escape("目标路径是一个已存在的文件，请更换安装目录")
        ));
        return;
    }
    if dir_is_non_empty(&dir) && !req.force {
        send_ui(format!(
            "{{\"event\":\"need_confirm\",\"dir\":\"{}\"}}",
            json_escape(&req.dir)
        ));
        return;
    }
    log("正在准备安装目录...".into(), 3);
    if let Err(e) = create_dir_all(&dir) {
        send_ui(format!(
            "{{\"event\":\"error\",\"message\":\"{}\"}}",
            json_escape(&format!("{}，可能无写入权限", e))
        ));
        return;
    }
    if !web_mode {
        for rel in [
            "runtime",
            "runtime/logs",
            "runtime/views",
            "runtime/cache",
            "runtime/temp",
            "public",
            "public/attachment",
        ] {
            if let Err(e) = create_dir_all(&dir.join(rel)) {
                send_ui(format!(
                    "{{\"event\":\"error\",\"message\":\"{}\"}}",
                    json_escape(&e)
                ));
                return;
            }
        }
    }

    // 本地项目第一个载荷为 xbcode.exe；网页应用第一个载荷为带网页元信息的启动器 launcher.exe
    let main_name = if web_mode { "launcher.exe" } else { "xbcode.exe" };
    let main_target = dir.join(main_name);
    log(format!("正在释放程序文件 {} ...", main_name), 5);
    let mut last_pct = 5u32;
    if let Err(e) = extract_streaming(
        &self_path,
        payload.xbcode_off,
        payload.xbcode_len,
        payload.xbcode_crc,
        &main_target,
        |written| {
            let pct = 5 + (written * 50 / payload.xbcode_len.max(1)) as u32;
            if pct >= last_pct + 5 {
                last_pct = pct;
                send_ui(format!(
                    "{{\"event\":\"log\",\"text\":\"正在释放 {} ... {}%\",\"percent\":{}}}",
                    main_name,
                    pct,
                    pct
                ));
            }
        },
    ) {
        send_ui(format!(
            "{{\"event\":\"error\",\"message\":\"{}\"}}",
            json_escape(&e)
        ));
        return;
    }
    log("程序主文件释放完成".into(), 56);

    if !web_mode {
        let launcher_target = dir.join("launcher.exe");
        if let Err(e) = extract_streaming(
            &self_path,
            payload.launcher_off,
            payload.launcher_len,
            payload.launcher_crc,
            &launcher_target,
            |_| {},
        ) {
            send_ui(format!(
                "{{\"event\":\"error\",\"message\":\"{}\"}}",
                json_escape(&e)
            ));
            return;
        }
    }
    let loader_target = dir.join("WebView2Loader.dll");
    if let Err(e) = extract_streaming(
        &self_path,
        payload.loader_off,
        payload.loader_len,
        payload.loader_crc,
        &loader_target,
        |_| {},
    ) {
        send_ui(format!(
            "{{\"event\":\"error\",\"message\":\"{}\"}}",
            json_escape(&e)
        ));
        return;
    }
    let uninstall_target = dir.join("uninstall.exe");
    if payload.uninstall_len > 0 {
        if let Err(e) = extract_streaming(
            &self_path,
            payload.uninstall_off,
            payload.uninstall_len,
            payload.uninstall_crc,
            &uninstall_target,
            |_| {},
        ) {
            send_ui(format!(
                "{{\"event\":\"error\",\"message\":\"{}\"}}",
                json_escape(&e)
            ));
            return;
        }
    }
    let ico_target = dir.join("logo.ico");
    if payload.ico_len > 0 {
        if let Err(e) = extract_small(&self_path, payload.ico_off, payload.ico_len, &ico_target) {
            send_ui(format!(
                "{{\"event\":\"error\",\"message\":\"{}\"}}",
                json_escape(&e)
            ));
            return;
        }
    }
    if payload.png_len > 0 {
        if let Err(e) = extract_small(&self_path, payload.png_off, payload.png_len, &dir.join("logo.png")) {
            send_ui(format!(
                "{{\"event\":\"error\",\"message\":\"{}\"}}",
                json_escape(&e)
            ));
            return;
        }
    }
    log("程序文件释放完成".into(), 60);

    // 将应用名称、版本号、更新地址与版权信息统一写入 config.json
    let mut cfg = read_existing_app_config(&dir);
    apply_meta_to_config(&mut cfg);
    write_app_config(&dir, &cfg);

    // 网页应用：无需执行数据库 / 站点数据安装，写入自动登录账号并创建快捷方式后即可完成
    if web_mode {
        write_auto_login(&dir, &req.admin_user, &req.admin_pass);
        log("正在写入自动登录配置与创建快捷方式...".into(), 88);
        create_app_shortcuts(&req.dir, &ico_target);
        write_install_record(&dir, &cfg.app_name, &cfg.package_name, &cfg.app_version);
        log("安装完成".into(), 96);
        send_ui(format!(
            "{{\"event\":\"done\",\"ok\":true,\"port\":0,\"adminUrl\":\"\",\"dir\":\"{}\",\"message\":\"{}\"}}",
            json_escape(&req.dir),
            json_escape("安装完成")
        ));
        return;
    }

    // 写入安装配置
    let config_path = dir.join(".xb-install.json");
    if let Err(e) = fs::write(&config_path, req.config_json()) {
        send_ui(format!(
            "{{\"event\":\"error\",\"message\":\"{}\"}}",
            json_escape(&format!("写入安装配置失败：{}", e))
        ));
        return;
    }
    log("[2/3] 正在执行系统安装...".into(), 64);
    let cfg_arg = format!("--config={}", config_path.to_string_lossy());
    let mut install_ok = false;
    let mut install_message = String::new();
    let mut admin_url = "/backend/".to_string();
    let mut port: u32 = 0;
    let mut last_json = String::new();
    let xbcode_str = main_target.to_string_lossy().to_string();
    let dir_str = req.dir.clone();
    let run_res = run_process_capture(
        &xbcode_str,
        &[
            "xb-build-install".to_string(),
            cfg_arg.clone(),
            "--force".to_string(),
        ],
        &dir_str,
        &mut |line| {
            let trimmed = line.trim();
            if trimmed.is_empty() {
                return;
            }
            debug_log(&format!("[install] {}", trimmed));
            if trimmed.starts_with('{') {
                last_json = trimmed.to_string();
            } else if trimmed.len() < 500 {
                send_ui(format!(
                    "{{\"event\":\"log\",\"text\":\"{}\",\"percent\":75}}",
                    json_escape(trimmed)
                ));
            }
        },
    );
    match run_res {
        Ok(code) => {
            let ok_flag = last_json.is_empty()
                || json_field_bool(&last_json, "ok").unwrap_or(code == 0);
            if let Some(msg) = json_field_string(&last_json, "message") {
                install_message = msg;
            }
            if let Some(url) = json_field_string(&last_json, "admin_url") {
                admin_url = url;
            }
            if let Some(p) = json_field_u32(&last_json, "port") {
                port = p;
            }
            install_ok = code == 0 && ok_flag;
        }
        Err(e) => {
            install_message = e;
        }
    }
    if !install_ok {
        let _ = fs::remove_file(&config_path);
        if install_message.is_empty() {
            install_message = "系统安装失败".into();
        }
        send_ui(format!(
            "{{\"event\":\"error\",\"message\":\"{}\"}}",
            json_escape(&install_message)
        ));
        return;
    }
    let _ = fs::remove_file(&config_path);
    log("[3/3] 安装完成".into(), 96);

    // 将安装时填写的管理员账号密码写入自动登录配置，启动器首次运行即可自动登录
    write_auto_login(&dir, &req.admin_user, &req.admin_pass);

    // 创建快捷方式（失败不影响安装结果）
    create_app_shortcuts(&req.dir, &ico_target);
    write_install_record(&dir, &cfg.app_name, &cfg.package_name, &cfg.app_version);

    if !admin_url.starts_with('/') {
        admin_url = format!("/{}", admin_url);
    }
    send_ui(format!(
        "{{\"event\":\"done\",\"ok\":true,\"port\":{},\"adminUrl\":\"{}\",\"dir\":\"{}\",\"message\":\"{}\"}}",
        port,
        json_escape(&admin_url),
        json_escape(&req.dir),
        json_escape(if install_message.is_empty() { "系统安装完成" } else { &install_message })
    ));
}

extern "system" fn wndproc(hwnd: HWND, msg: u32, wp: WPARAM, lp: LPARAM) -> LRESULT {
    if let Some(r) = unsafe { win::chrome_on_message(hwnd, msg, wp, lp) } {
        return r;
    }
    match msg {
        WM_SIZE => {
            unsafe {
                webview::resize(hwnd);
            }
            0
        }
        WM_UI_EVENT => {
            let pending: Vec<String> = {
                let mut q = UI_QUEUE.lock().unwrap();
                q.drain(..).collect()
            };
            for item in pending {
                unsafe {
                    webview::post_json(&item);
                }
            }
            0
        }
        WM_CLOSE => {
            unsafe {
                DestroyWindow(hwnd);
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

fn on_web_ready() {
    unsafe {
        webview::navigate_to_string(INSTALLER_HTML);
    }
}

fn send_init_event() {
    let guard = INIT_STATE.lock().unwrap();
    if let Some(state) = guard.as_ref() {
        let installed = INSTALLED_STATE.lock().ok().and_then(|g| g.clone());
        let (has_installed, inst_dir, inst_name, inst_version, init_dir) = if let Some(info) = &installed {
            (true, info.dir.clone(), info.name.clone(), info.version.clone(), info.dir.clone())
        } else {
            (
                false,
                String::new(),
                String::new(),
                String::new(),
                "C:/XbCodeApp/xbcode".to_string(),
            )
        };
        debug_log(&format!("[installer] sending init event, icon b64 len={}, meta={}", state.png_b64.len(), state.meta));
        let auto_update = AUTO_UPDATE_DIR
            .lock()
            .ok()
            .and_then(|g| g.clone())
            .map(|v| !v.trim().is_empty())
            .unwrap_or(false);
        send_ui(format!(
            "{{\"event\":\"init\",\"dir\":\"{}\",\"icon\":\"data:image/png;base64,{}\",\"meta\":{},\"installed\":{},\"installedDir\":\"{}\",\"installedVersion\":\"{}\",\"installedName\":\"{}\",\"autoUpdate\":{}}}",
            json_escape(&init_dir),
            state.png_b64,
            if state.meta.trim().is_empty() { "{}" } else { &state.meta },
            if has_installed { "true" } else { "false" },
            json_escape(&inst_dir),
            json_escape(&inst_version),
            json_escape(&inst_name),
            if auto_update { "true" } else { "false" }
        ));
    }
}

fn on_web_message(raw: &str) {
    let raw = raw.trim();
    debug_log(&format!("[installer] message: {}", raw));
    // 消息格式：cmd 或 cmd\nfield1\nfield2...
    let parts: Vec<&str> = raw.split('\n').collect();
    let cmd = parts.first().copied().unwrap_or("").trim();
    match cmd {
        "ready" => {
            send_init_event();
            // 自动更新模式：界面就绪后无需用户点击，直接进入更新流程并展示安装进度
            let auto_dir = AUTO_UPDATE_DIR.lock().ok().and_then(|g| g.clone());
            if let Some(dir) = auto_dir {
                if !dir.trim().is_empty() {
                    send_ui("{\"event\":\"started\"}".into());
                    std::thread::spawn(move || run_manual_update(dir));
                }
            }
        }
        "browse" => {
            let hwnd = HWND_STATE.load(Ordering::SeqCst) as HWND;
            match unsafe { pick_folder(hwnd, "选择安装目录") } {
                Some(path) => {
                    let path = path.replace('\\', "/");
                    send_ui(format!(
                        "{{\"event\":\"picked_dir\",\"path\":\"{}\"}}",
                        json_escape(&path)
                    ));
                }
                None => send_ui("{\"event\":\"picked_dir\",\"canceled\":true}".into()),
            }
        }
        "install" => {
            // install\ndir\ndbType\nsqlitePath\nprefix\ndbHost\ndbPort\ndbName\ndbUser\ndbPass\nredisEnabled\nredisHost\nredisPort\nredisPass\nredisPrefix\nwebName\nwebUrl\nadminUser\nadminPass\nforce
            match InstallRequest::from_parts(&parts) {
                Ok(req) => {
                    let dir = PathBuf::from(&req.dir);
                    if file_exists(&dir) && !is_dir(&dir) {
                        send_ui(format!(
                            "{{\"event\":\"error\",\"message\":\"{}\"}}",
                            json_escape("目标路径是一个已存在的文件，请更换安装目录")
                        ));
                        return;
                    }
                    if dir_is_non_empty(&dir) && !req.force {
                        send_ui(format!(
                            "{{\"event\":\"need_confirm\",\"dir\":\"{}\"}}",
                            json_escape(&req.dir)
                        ));
                        return;
                    }
                    send_ui("{\"event\":\"started\"}".into());
                    std::thread::spawn(move || run_install(req));
                }
                Err(msg) => {
                    send_ui(format!(
                        "{{\"event\":\"error\",\"message\":\"{}\"}}",
                        json_escape(&msg)
                    ));
                }
            }
        }
        "update" => {
            let dir_raw = parts.get(1).copied().unwrap_or("").trim().replace('\\', "/");
            if dir_raw.is_empty() {
                send_ui(format!(
                    "{{\"event\":\"error\",\"message\":\"{}\"}}",
                    json_escape("未检测到已安装目录")
                ));
                return;
            }
            let dir = PathBuf::from(&dir_raw);
            if !is_dir(&dir) || !file_exists(&dir.join("config.json")) || !file_exists(&dir.join("launcher.exe")) {
                send_ui(format!(
                    "{{\"event\":\"error\",\"message\":\"{}\"}}",
                    json_escape("未找到已安装的应用程序，请确认安装目录未被移动或卸载")
                ));
                return;
            }
            send_ui("{\"event\":\"started\"}".into());
            std::thread::spawn(move || run_manual_update(dir_raw));
        }
        "finish" => {
            let run_flag = parts.get(1).copied().unwrap_or("0").trim() == "1";
            let dir = parts.get(2).copied().unwrap_or("").trim().to_string();
            if run_flag && !dir.is_empty() {
                let launcher = PathBuf::from(&dir).join("launcher.exe");
                if file_exists(&launcher) {
                    unsafe {
                        let app_w = wide(&launcher.to_string_lossy());
                        let args: Vec<String> = Vec::new();
                        let cmd = format!("\"{}\"", launcher.to_string_lossy());
                        let mut cmd_w = cmd.encode_utf16().chain(std::iter::once(0)).collect::<Vec<u16>>();
                        let cwd_w = wide(&dir);
                        let mut si: STARTUPINFOW = std::mem::zeroed();
                        si.cb = std::mem::size_of::<STARTUPINFOW>() as u32;
                        let mut pi: PROCESS_INFORMATION = std::mem::zeroed();
                        let _ = args;
                        let ok = CreateProcessW(
                            app_w.as_ptr(),
                            cmd_w.as_mut_ptr(),
                            null_mut(),
                            null_mut(),
                            0,
                            0,
                            null_mut(),
                            cwd_w.as_ptr(),
                            &mut si,
                            &mut pi,
                        );
                        if ok != 0 {
                            CloseHandle(pi.hThread);
                            CloseHandle(pi.hProcess);
                        } else {
                            debug_log("[installer] failed to launch launcher");
                        }
                    }
                }
            }
            dismiss_ui();
        }
        "close" => dismiss_ui(),
        _ => {}
    }
}

fn main() {
    unsafe {
        SetProcessDPIAware();
        CoInitializeEx(null_mut(), 2);
    }
    debug_log("[installer] start");
    let payload = match load_payload() {
        Ok(p) => p,
        Err(e) => {
            unsafe {
                show_message_box(&e, "安装程序", MB_OK | MB_ICONERROR);
            }
            return;
        }
    };
    let self_path = exe_path();
    // 读取图标 PNG 与元信息
    let png_bytes = if payload.png_len > 0 {
        read_range(&self_path, payload.png_off, payload.png_len).unwrap_or_default()
    } else {
        Vec::new()
    };
    let meta_bytes = if payload.meta_len > 0 {
        read_range(&self_path, payload.meta_off, payload.meta_len).unwrap_or_default()
    } else {
        Vec::new()
    };
    let meta = String::from_utf8_lossy(&meta_bytes).to_string();
    let meta_app_name = sanitize_app_name(&json_field_string(&meta, "name").unwrap_or_default());
    let meta_version = sanitize_version(&json_field_string(&meta, "version").unwrap_or_default());
    let meta_mode = json_field_string(&meta, "mode").unwrap_or_default();
    let meta_package = json_field_string(&meta, "package_name")
        .unwrap_or_default()
        .trim()
        .to_lowercase();
    if let Ok(mut g) = APP_NAME.lock() {
        *g = meta_app_name.clone();
    }
    if let Ok(mut g) = APP_VERSION.lock() {
        *g = meta_version.clone();
    }
    if let Ok(mut g) = PACKAGE_NAME.lock() {
        *g = meta_package.clone();
    }
    if let Ok(mut g) = APP_MODE.lock() {
        *g = if meta_mode.trim() == "web" { "web".to_string() } else { "local".to_string() };
    }
    if let Some(base) = json_field_string(&meta, "update_base_url") {
        if let Ok(mut g) = UPDATE_BASE_META.lock() {
            *g = Some(base.trim().to_string());
        }
    }
    if let Some(name) = json_field_string(&meta, "about_name") {
        if let Ok(mut g) = ABOUT_NAME_META.lock() {
            *g = Some(name.trim().to_string());
        }
    }
    if let Some(url) = json_field_string(&meta, "about_url") {
        if let Ok(mut g) = ABOUT_URL_META.lock() {
            *g = Some(url.trim().to_string());
        }
    }
    // 检测系统是否已安装当前应用（按应用包名匹配，已安装则界面进入更新模式）
    let installed = detect_installed(&meta_app_name, &meta_version, &meta_package);
    if let Some(info) = &installed {
        debug_log(&format!(
            "[installer] detected installed app: package={} name={} version={} dir={}",
            meta_package, info.name, info.version, info.dir
        ));
    }
    if let Ok(mut g) = INSTALLED_STATE.lock() {
        *g = installed;
    }
    // 自动更新静默模式：由新版启动器下载更新包后带 --silent-update --dir=<安装目录> 调用
    let cli_args: Vec<String> = std::env::args().collect();
    if cli_args.iter().any(|a| a.trim() == "--silent-update") {
        let mut target_dir = String::new();
        for a in &cli_args {
            if let Some(v) = a.trim().strip_prefix("--dir=") {
                target_dir = v.trim_matches('"').replace('\\', "/");
            }
        }
        if !target_dir.is_empty() {
            run_silent_update(&payload, &self_path, &PathBuf::from(target_dir));
        }
        return;
    }
    // 自动更新界面模式：由新版启动器下载更新包后带 --auto-update --dir=<安装目录> 调用，
    // 自动进入更新界面并开始覆盖更新，展示安装进度并在完成后重启新版启动器
    if cli_args.iter().any(|a| a.trim() == "--auto-update") {
        let mut target_dir = String::new();
        for a in &cli_args {
            if let Some(v) = a.trim().strip_prefix("--dir=") {
                target_dir = v.trim_matches('"').replace('\\', "/");
            }
        }
        if !target_dir.is_empty() {
            let target_path = PathBuf::from(&target_dir);
            if is_dir(&target_path) && file_exists(&target_path.join("config.json")) {
                let cfg = read_existing_app_config(&target_path);
                let info = InstalledInfo {
                    dir: target_dir.clone(),
                    name: if cfg.app_name.trim().is_empty() {
                        meta_app_name.clone()
                    } else {
                        cfg.app_name.trim().to_string()
                    },
                    version: cfg.app_version.trim().to_string(),
                };
                if let Ok(mut g) = INSTALLED_STATE.lock() {
                    *g = Some(info);
                }
            }
            if let Ok(mut g) = AUTO_UPDATE_DIR.lock() {
                *g = Some(target_dir);
            }
        }
    }
    let install_title = format_app_title(&meta_app_name, &meta_version);
    let png_b64 = base64_encode(&png_bytes);
    // 缓存 WebView2Loader.dll 到 LocalAppData
    let setup_dir = app_data_dir();
    let loader_cache = setup_dir.join("WebView2Loader.dll");
    let loader_ok = if file_exists(&loader_cache)
        && fs::metadata(&loader_cache).map(|m| m.len()).unwrap_or(0) == payload.loader_len
    {
        true
    } else {
        let _ = create_dir_all(&setup_dir);
        match read_range(&self_path, payload.loader_off, payload.loader_len) {
            Ok(data) => fs::write(&loader_cache, data).is_ok(),
            Err(_) => false,
        }
    };
    if !loader_ok {
        unsafe {
            show_message_box(
                "释放 WebView2Loader.dll 失败，请检查目录写入权限",
                &install_title,
                MB_OK | MB_ICONERROR,
            );
        }
        return;
    }
    *INIT_STATE.lock().unwrap() = Some(InitState {
        payload,
        png_b64,
        meta,
    });

    let hwnd = unsafe {
        let spec = WindowSpec {
            class_name: "XbCodeSetupWindow".to_string(),
            title: install_title.clone(),
            width: 1042,
            height: 793,
            style: WS_POPUP | WS_THICKFRAME | WS_SYSMENU | WS_MINIMIZEBOX,
            ex_style: WS_EX_APPWINDOW,
            resizable: false,
            custom_chrome: true,
        };
        let hwnd = create_centered_window(&spec, wndproc);
        if hwnd.is_null() {
            show_message_box("创建安装窗口失败", &install_title, MB_OK | MB_ICONERROR);
            return;
        }
        HWND_STATE.store(hwnd as usize, Ordering::SeqCst);
        ShowWindow(hwnd, SW_SHOW);
        UpdateWindow(hwnd);
        hwnd
    };

    webview::set_content_insets(0, TITLEBAR_HEIGHT, 0, 0);
    let user_data = setup_dir.join("WebView2");
    let loader_str = loader_cache.to_string_lossy().to_string();
    let ud_str = user_data.to_string_lossy().to_string();
    let config = webview::WebViewConfig {
        menu_enabled: false,
        external_links: false,
        on_ready: on_web_ready,
        on_message: on_web_message,
        on_nav_done: None,
    };
    if let Err(e) = webview::init(hwnd, &loader_str, &ud_str, config) {
        debug_log(&format!("[installer] webview init failed: {}", e));
        unsafe {
            show_message_box(&format!("初始化界面失败：{}", e), &install_title, MB_OK | MB_ICONERROR);
            DestroyWindow(hwnd);
        }
        return;
    }
    unsafe {
        message_loop();
        webview::close();
    }
    debug_log("[installer] exit");
}
