// WebView2 原生 COM 封装（纯 std，无外部依赖，仅使用本机 WebView2 Runtime）
#![allow(non_snake_case, non_camel_case_types, dead_code, clippy::all)]

use crate::win::*;
use std::ffi::c_void;
use std::ptr::{null, null_mut};
use std::sync::atomic::{AtomicBool, AtomicI32, AtomicUsize, Ordering};

type QiFn = extern "system" fn(*mut c_void, *const c_void, *mut *mut c_void) -> HRESULT;
type RefFn = extern "system" fn(*mut c_void) -> u32;

#[repr(C)]
struct EnvVtbl {
    qi: QiFn,
    add_ref: RefFn,
    release: RefFn,
    invoke: extern "system" fn(*mut c_void, HRESULT, *mut c_void) -> HRESULT,
}

#[repr(C)]
struct EventVtbl {
    qi: QiFn,
    add_ref: RefFn,
    release: RefFn,
    invoke: extern "system" fn(*mut c_void, *mut c_void, *mut c_void) -> HRESULT,
}

#[repr(C)]
struct Obj {
    vtbl: *const c_void,
    refs: AtomicI32,
}

unsafe impl Sync for Obj {}

static HWND_ADDR: AtomicUsize = AtomicUsize::new(0);
static ENV_ADDR: AtomicUsize = AtomicUsize::new(0);
static CTRL_ADDR: AtomicUsize = AtomicUsize::new(0);
static WV_ADDR: AtomicUsize = AtomicUsize::new(0);
static READY_FLAG: AtomicBool = AtomicBool::new(false);
static NAV_DONE_FLAG: AtomicBool = AtomicBool::new(false);
static INSET_LEFT: AtomicI32 = AtomicI32::new(0);
static INSET_TOP: AtomicI32 = AtomicI32::new(0);
static INSET_RIGHT: AtomicI32 = AtomicI32::new(0);
static INSET_BOTTOM: AtomicI32 = AtomicI32::new(0);

pub fn set_content_insets(left: i32, top: i32, right: i32, bottom: i32) {
    INSET_LEFT.store(left, Ordering::SeqCst);
    INSET_TOP.store(top, Ordering::SeqCst);
    INSET_RIGHT.store(right, Ordering::SeqCst);
    INSET_BOTTOM.store(bottom, Ordering::SeqCst);
}

unsafe fn content_bounds(hwnd: HWND) -> RECT {
    let mut rect = client_rect(hwnd);
    rect.left += INSET_LEFT.load(Ordering::SeqCst);
    rect.top += INSET_TOP.load(Ordering::SeqCst);
    rect.right -= INSET_RIGHT.load(Ordering::SeqCst);
    rect.bottom -= INSET_BOTTOM.load(Ordering::SeqCst);
    if rect.right <= rect.left {
        rect.right = rect.left + 1;
    }
    if rect.bottom <= rect.top {
        rect.bottom = rect.top + 1;
    }
    rect
}

static ON_READY_ADDR: AtomicUsize = AtomicUsize::new(0);
static ON_MESSAGE_ADDR: AtomicUsize = AtomicUsize::new(0);
static ON_NAV_DONE_ADDR: AtomicUsize = AtomicUsize::new(0);

type ReadyCb = fn();
type MessageCb = fn(&str);
type NavDoneCb = fn(bool);

static mut EXTERNAL_LINKS: bool = false;
static mut DISABLE_MENU: bool = false;

extern "system" fn qi(this: *mut c_void, _riid: *const c_void, ppv: *mut *mut c_void) -> HRESULT {
    unsafe {
        *ppv = this;
    }
    0
}
extern "system" fn add_ref(this: *mut c_void) -> u32 {
    unsafe {
        let obj = &*(this as *const Obj);
        (obj.refs.fetch_add(1, Ordering::SeqCst) + 1) as u32
    }
}
extern "system" fn release(this: *mut c_void) -> u32 {
    unsafe {
        let obj = &*(this as *const Obj);
        let prev = obj.refs.fetch_sub(1, Ordering::SeqCst);
        if prev <= 1 { 0 } else { (prev - 1) as u32 }
    }
}

unsafe fn vfunc<F: Copy>(ptr: *mut c_void, idx: usize) -> F {
    let vtbl = *(ptr as *mut *const *const ());
    std::mem::transmute_copy(&*vtbl.add(idx))
}

fn callback_ptr(addr: &AtomicUsize) -> Option<usize> {
    let v = addr.load(Ordering::SeqCst);
    if v == 0 { None } else { Some(v) }
}

// ---------- ICoreWebView2CreateCoreWebView2EnvironmentCompletedHandler ----------
static ENV_VTBL: EnvVtbl = EnvVtbl {
    qi,
    add_ref,
    release,
    invoke: env_created,
};
static ENV_OBJ: Obj = Obj {
    vtbl: &ENV_VTBL as *const _ as *const c_void,
    refs: AtomicI32::new(1),
};

extern "system" fn env_created(_this: *mut c_void, hr: HRESULT, env: *mut c_void) -> HRESULT {
    debug_log(&format!("[webview] environment created hr=0x{:08x}", hr));
    if hr < 0 || env.is_null() {
        return 0;
    }
    unsafe {
        let addref: RefFn = vfunc(env, 1);
        addref(env);
        ENV_ADDR.store(env as usize, Ordering::SeqCst);
        let hwnd = HWND_ADDR.load(Ordering::SeqCst) as HWND;
        static CTRL_VTBL: EnvVtbl = EnvVtbl {
            qi,
            add_ref,
            release,
            invoke: ctrl_created,
        };
        static CTRL_OBJ: Obj = Obj {
            vtbl: &CTRL_VTBL as *const _ as *const c_void,
            refs: AtomicI32::new(1),
        };
        let create_ctrl: extern "system" fn(*mut c_void, HWND, *mut c_void) -> HRESULT = vfunc(env, 3);
        let r = create_ctrl(env, hwnd, &CTRL_OBJ as *const _ as *mut c_void);
        if r < 0 {
            debug_log(&format!("[webview] CreateCoreWebView2Controller failed 0x{:08x}", r));
        }
    }
    0
}

// ---------- ICoreWebView2CreateCoreWebView2ControllerCompletedHandler ----------
static CTRL_VTBL_IMPL: () = ();

extern "system" fn ctrl_created(_this: *mut c_void, hr: HRESULT, controller: *mut c_void) -> HRESULT {
    debug_log(&format!("[webview] controller created hr=0x{:08x}", hr));
    if hr < 0 || controller.is_null() {
        return 0;
    }
    unsafe {
        let addref: RefFn = vfunc(controller, 1);
        addref(controller);
        CTRL_ADDR.store(controller as usize, Ordering::SeqCst);
        // 设置位置与可见性
        let hwnd = HWND_ADDR.load(Ordering::SeqCst) as HWND;
        let rect = content_bounds(hwnd);
        let put_bounds: extern "system" fn(*mut c_void, *const RECT) -> HRESULT = vfunc(controller, 6);
        put_bounds(controller, &rect);
        let put_visible: extern "system" fn(*mut c_void, i32) -> HRESULT = vfunc(controller, 4);
        put_visible(controller, 1);
        // 获取 CoreWebView2
        let mut wv: *mut c_void = null_mut();
        let get_wv: extern "system" fn(*mut c_void, *mut *mut c_void) -> HRESULT = vfunc(controller, 25);
        if get_wv(controller, &mut wv) < 0 || wv.is_null() {
            debug_log("[webview] get_CoreWebView2 failed");
            return 0;
        }
        let addref_ref: RefFn = vfunc(wv, 1);
        addref_ref(wv);
        WV_ADDR.store(wv as usize, Ordering::SeqCst);
        // 设置
        let mut settings: *mut c_void = null_mut();
        let get_settings: extern "system" fn(*mut c_void, *mut *mut c_void) -> HRESULT = vfunc(wv, 3);
        if get_settings(wv, &mut settings) >= 0 && !settings.is_null() {
            let put_status: extern "system" fn(*mut c_void, i32) -> HRESULT = vfunc(settings, 10);
            put_status(settings, 0);
            let put_msg: extern "system" fn(*mut c_void, i32) -> HRESULT = vfunc(settings, 6);
            put_msg(settings, 1);
            if DISABLE_MENU {
                let put_ctx: extern "system" fn(*mut c_void, i32) -> HRESULT = vfunc(settings, 14);
                put_ctx(settings, 0);
                let put_devtools: extern "system" fn(*mut c_void, i32) -> HRESULT = vfunc(settings, 12);
                put_devtools(settings, 0);
            }
        }
        // 事件：web message
        static MSG_VTBL: EventVtbl = EventVtbl {
            qi,
            add_ref,
            release,
            invoke: on_web_message,
        };
        static MSG_OBJ: Obj = Obj {
            vtbl: &MSG_VTBL as *const _ as *const c_void,
            refs: AtomicI32::new(1),
        };
        let add_msg: extern "system" fn(*mut c_void, *mut c_void, *mut i64) -> HRESULT = vfunc(wv, 34);
        let mut tok: i64 = 0;
        add_msg(wv, &MSG_OBJ as *const _ as *mut c_void, &mut tok);
        // 事件：导航完成
        static NAV_VTBL: EventVtbl = EventVtbl {
            qi,
            add_ref,
            release,
            invoke: on_navigation_completed,
        };
        static NAV_OBJ: Obj = Obj {
            vtbl: &NAV_VTBL as *const _ as *const c_void,
            refs: AtomicI32::new(1),
        };
        let add_nav: extern "system" fn(*mut c_void, *mut c_void, *mut i64) -> HRESULT = vfunc(wv, 15);
        let mut tok3: i64 = 0;
        add_nav(wv, &NAV_OBJ as *const _ as *mut c_void, &mut tok3);
        // 事件：新窗口请求（在系统默认浏览器打开）
        if EXTERNAL_LINKS {
            static NEWWIN_VTBL: EventVtbl = EventVtbl {
                qi,
                add_ref,
                release,
                invoke: on_new_window,
            };
            static NEWWIN_OBJ: Obj = Obj {
                vtbl: &NEWWIN_VTBL as *const _ as *const c_void,
                refs: AtomicI32::new(1),
            };
            let add_new: extern "system" fn(*mut c_void, *mut c_void, *mut i64) -> HRESULT = vfunc(wv, 44);
            let mut tok4: i64 = 0;
            add_new(wv, &NEWWIN_OBJ as *const _ as *mut c_void, &mut tok4);
        }
        // 事件：右键菜单请求（菜单启用时过滤「返回」「另存为」「检查」等项）
        if !DISABLE_MENU {
            static CTX_VTBL: EventVtbl = EventVtbl {
                qi,
                add_ref,
                release,
                invoke: on_context_menu_requested,
            };
            static CTX_OBJ: Obj = Obj {
                vtbl: &CTX_VTBL as *const _ as *const c_void,
                refs: AtomicI32::new(1),
            };
            // ICoreWebView2_11 IID：{0be78e56-c193-4051-b943-23b460c08bdb}
            const IID_WEBVIEW2_11: [u8; 16] = [
                0x56, 0x8e, 0xe7, 0x0b, 0x93, 0xc1, 0x51, 0x40, 0xb9, 0x43, 0x23, 0xb4, 0x60, 0xc0, 0x8b, 0xdb,
            ];
            let qi_fn: extern "system" fn(*mut c_void, *const c_void, *mut *mut c_void) -> HRESULT = vfunc(wv, 0);
            let mut wv11: *mut c_void = null_mut();
            let qi_hr = qi_fn(wv, IID_WEBVIEW2_11.as_ptr() as *const c_void, &mut wv11);
            if qi_hr >= 0 && !wv11.is_null() {
                let add_ctx: extern "system" fn(*mut c_void, *mut c_void, *mut i64) -> HRESULT = vfunc(wv11, 100);
                let mut tok5: i64 = 0;
                let hr = add_ctx(wv11, &CTX_OBJ as *const _ as *mut c_void, &mut tok5);
                debug_log(&format!("[webview] add_ContextMenuRequested hr=0x{:08x}", hr));
                let rel: RefFn = vfunc(wv11, 2);
                rel(wv11);
            } else {
                debug_log(&format!("[webview] ICoreWebView2_11 unavailable hr=0x{:08x}", qi_hr));
            }
        }
        READY_FLAG.store(true, Ordering::SeqCst);
        if let Some(ptr) = callback_ptr(&ON_READY_ADDR) {
            let cb: ReadyCb = std::mem::transmute(ptr);
            cb();
        }
    }
    0
}

extern "system" fn on_web_message(_this: *mut c_void, _sender: *mut c_void, args: *mut c_void) -> HRESULT {
    unsafe {
        let mut p: *mut u16 = null_mut();
        let try_string: extern "system" fn(*mut c_void, *mut *mut u16) -> HRESULT = vfunc(args, 5);
        let mut hr = try_string(args, &mut p);
        if hr < 0 || p.is_null() {
            let get_json: extern "system" fn(*mut c_void, *mut *mut u16) -> HRESULT = vfunc(args, 4);
            hr = get_json(args, &mut p);
        }
        if hr >= 0 && !p.is_null() {
            let text = from_wide(p);
            CoTaskMemFree(p as *mut c_void);
            if let Some(ptr) = callback_ptr(&ON_MESSAGE_ADDR) {
                let cb: MessageCb = std::mem::transmute(ptr);
                cb(&text);
            }
        }
    }
    0
}

extern "system" fn on_navigation_completed(_this: *mut c_void, _sender: *mut c_void, args: *mut c_void) -> HRESULT {
    unsafe {
        let mut success: i32 = 0;
        if !args.is_null() {
            let get_success: extern "system" fn(*mut c_void, *mut i32) -> HRESULT = vfunc(args, 3);
            get_success(args, &mut success);
        }
        if success != 0 {
            NAV_DONE_FLAG.store(true, Ordering::SeqCst);
        }
        debug_log(&format!("[webview] navigation completed success={}", success));
        if let Some(ptr) = callback_ptr(&ON_NAV_DONE_ADDR) {
            let cb: NavDoneCb = std::mem::transmute(ptr);
            cb(success != 0);
        }
    }
    0
}

extern "system" fn on_new_window(_this: *mut c_void, _sender: *mut c_void, args: *mut c_void) -> HRESULT {
    unsafe {
        let mut p: *mut u16 = null_mut();
        let get_uri: extern "system" fn(*mut c_void, *mut *mut u16) -> HRESULT = vfunc(args, 3);
        if get_uri(args, &mut p) >= 0 && !p.is_null() {
            let uri = from_wide(p);
            CoTaskMemFree(p as *mut c_void);
            if uri.starts_with("http://") || uri.starts_with("https://") {
                shell_open(&uri);
            }
        }
        let put_handled: extern "system" fn(*mut c_void, i32) -> HRESULT = vfunc(args, 6);
        put_handled(args, 1);
    }
    0
}

/// 提取右键菜单项标签文本（去掉快捷键后缀如 (&N)、省略号）
fn normalized_menu_label(label: &str) -> String {
    let s = label.trim();
    let s = s.split("(&").next().unwrap_or(s);
    let s = s.split("（&").next().unwrap_or(s);
    s.trim()
        .trim_end_matches('…')
        .trim_end_matches("...")
        .to_lowercase()
}

/// 右键菜单中需要隐藏的内置项：返回 / 另存为 / 检查
fn context_menu_item_blocked(name: &str, label: &str) -> bool {
    let normalized_name: String = name
        .trim()
        .to_lowercase()
        .chars()
        .filter(|c| c.is_ascii_alphanumeric())
        .collect();
    if matches!(
        normalized_name.as_str(),
        "back" | "saveas" | "savepageas" | "inspect" | "inspectelement"
    ) {
        return true;
    }
    matches!(
        normalized_menu_label(label).as_str(),
        "back" | "返回" | "save as" | "另存为" | "inspect" | "inspect element" | "检查"
    )
}

extern "system" fn on_context_menu_requested(
    _this: *mut c_void,
    _sender: *mut c_void,
    args: *mut c_void,
) -> HRESULT {
    unsafe {
        if args.is_null() {
            return 0;
        }
        let mut items: *mut c_void = null_mut();
        let get_items: extern "system" fn(*mut c_void, *mut *mut c_void) -> HRESULT = vfunc(args, 3);
        if get_items(args, &mut items) < 0 || items.is_null() {
            return 0;
        }
        let mut count: u32 = 0;
        let get_count: extern "system" fn(*mut c_void, *mut u32) -> HRESULT = vfunc(items, 3);
        if get_count(items, &mut count) >= 0 {
            let get_value: extern "system" fn(*mut c_void, u32, *mut *mut c_void) -> HRESULT = vfunc(items, 4);
            let remove_at: extern "system" fn(*mut c_void, u32) -> HRESULT = vfunc(items, 5);
            // 从后往前遍历并移除，避免删除后索引偏移
            let mut i = count;
            while i > 0 {
                i -= 1;
                let mut item: *mut c_void = null_mut();
                if get_value(items, i, &mut item) < 0 || item.is_null() {
                    continue;
                }
                let read_string = |obj: *mut c_void, idx: usize| -> String {
                    let mut ptr: *mut u16 = null_mut();
                    let getter: extern "system" fn(*mut c_void, *mut *mut u16) -> HRESULT = vfunc(obj, idx);
                    if getter(obj, &mut ptr) >= 0 && !ptr.is_null() {
                        let text = from_wide(ptr);
                        CoTaskMemFree(ptr as *mut c_void);
                        text
                    } else {
                        String::new()
                    }
                };
                let name = read_string(item, 3);
                let label = read_string(item, 4);
                if context_menu_item_blocked(&name, &label) {
                    remove_at(items, i);
                }
                let release_item: RefFn = vfunc(item, 2);
                release_item(item);
            }
        }
        let release_items: RefFn = vfunc(items, 2);
        release_items(items);
    }
    0
}

pub struct WebViewConfig {
    pub menu_enabled: bool,
    pub external_links: bool,
    pub on_ready: ReadyCb,
    pub on_message: MessageCb,
    pub on_nav_done: Option<NavDoneCb>,
}

pub fn init(hwnd: HWND, loader_dll: &str, user_data_dir: &str, config: WebViewConfig) -> Result<(), String> {
    unsafe {
        if user_data_dir.trim().is_empty() {
            return Err("WebView2 用户数据目录不能为空".into());
        }
        let _ = create_dir_all(std::path::Path::new(user_data_dir));
        HWND_ADDR.store(hwnd as usize, Ordering::SeqCst);
        ON_READY_ADDR.store(config.on_ready as usize, Ordering::SeqCst);
        ON_MESSAGE_ADDR.store(config.on_message as usize, Ordering::SeqCst);
        if let Some(f) = config.on_nav_done {
            ON_NAV_DONE_ADDR.store(f as usize, Ordering::SeqCst);
        }
        EXTERNAL_LINKS = config.external_links;
        DISABLE_MENU = !config.menu_enabled;
        let dll_w = wide(loader_dll);
        let lib = LoadLibraryW(dll_w.as_ptr());
        if lib.is_null() {
            return Err(format!("无法加载 WebView2Loader.dll：{}", loader_dll));
        }
        debug_log(&format!("[webview] loader loaded at {:p}", lib));
        let proc = GetProcAddress(lib, b"CreateCoreWebView2EnvironmentWithOptions\0".as_ptr());
        if proc.is_null() {
            return Err("WebView2Loader.dll 缺少 CreateCoreWebView2EnvironmentWithOptions 导出".into());
        }
        let create: extern "system" fn(LPCWSTR, LPCWSTR, *mut c_void, *mut c_void) -> HRESULT = std::mem::transmute(proc);
        let ud_w = wide(user_data_dir);
        let r = create(
            null(),
            ud_w.as_ptr(),
            null_mut(),
            &ENV_OBJ as *const _ as *mut c_void,
        );
        if r < 0 {
            return Err(format!("创建 WebView2 环境失败：0x{:08x}", r));
        }
        Ok(())
    }
}

pub fn is_ready() -> bool {
    READY_FLAG.load(Ordering::SeqCst)
}

pub unsafe fn navigate_to_string(html: &str) {
    let wv = WV_ADDR.load(Ordering::SeqCst) as *mut c_void;
    if wv.is_null() {
        return;
    }
    let w = wide(html);
    let f: extern "system" fn(*mut c_void, LPCWSTR) -> HRESULT = vfunc(wv, 6);
    let r = f(wv, w.as_ptr());
    if r < 0 {
        debug_log(&format!("[webview] NavigateToString failed 0x{:08x}", r));
    }
}

pub unsafe fn navigate(url: &str) {
    let wv = WV_ADDR.load(Ordering::SeqCst) as *mut c_void;
    if wv.is_null() {
        return;
    }
    let w = wide(url);
    let f: extern "system" fn(*mut c_void, LPCWSTR) -> HRESULT = vfunc(wv, 5);
    let r = f(wv, w.as_ptr());
    if r < 0 {
        debug_log(&format!("[webview] Navigate failed 0x{:08x}", r));
    }
}

pub unsafe fn execute_script(js: &str) {
    let wv = WV_ADDR.load(Ordering::SeqCst) as *mut c_void;
    if wv.is_null() {
        return;
    }
    let w = wide(js);
    let f: extern "system" fn(*mut c_void, LPCWSTR, *mut c_void) -> HRESULT = vfunc(wv, 29);
    let r = f(wv, w.as_ptr(), null_mut());
    if r < 0 {
        debug_log(&format!("[webview] ExecuteScript failed 0x{:08x}", r));
    }
}

/// 向页面发送 JSON 文本消息（JS 监听 window.chrome.webview 的 message 事件）
pub unsafe fn post_json(json: &str) {
    let wv = WV_ADDR.load(Ordering::SeqCst) as *mut c_void;
    if wv.is_null() {
        return;
    }
    let w = wide(json);
    let f: extern "system" fn(*mut c_void, LPCWSTR) -> HRESULT = vfunc(wv, 32);
    let r = f(wv, w.as_ptr());
    debug_log(&format!("[webview] PostWebMessageAsJson len={} r=0x{:08x}", json.len(), r));
}

pub unsafe fn resize(hwnd: HWND) {
    let ctrl = CTRL_ADDR.load(Ordering::SeqCst) as *mut c_void;
    if ctrl.is_null() {
        return;
    }
    let rect = content_bounds(hwnd);
    let put_bounds: extern "system" fn(*mut c_void, *const RECT) -> HRESULT = vfunc(ctrl, 6);
    put_bounds(ctrl, &rect);
}

/// 刷新当前页面
pub unsafe fn reload() {
    if !is_ready() {
        return;
    }
    execute_script("window.location.reload();");
}

pub unsafe fn close() {
    let ctrl = CTRL_ADDR.load(Ordering::SeqCst) as *mut c_void;
    if !ctrl.is_null() {
        let close_ctrl: extern "system" fn(*mut c_void) -> HRESULT = vfunc(ctrl, 24);
        close_ctrl(ctrl);
    }
}
