// 将 .ico 图标资源写入 Windows PE 可执行文件（RT_ICON + RT_GROUP_ICON）
// 用法：iconpatch.exe <target.exe> <icon.ico>
#![allow(non_snake_case, non_camel_case_types, dead_code)]

use std::ffi::c_void;
use std::fs;
use std::os::windows::ffi::OsStrExt;
use std::ptr::null_mut;

type HANDLE = *mut c_void;
type LPCWSTR = *const u16;
const RT_ICON: LPCWSTR = 3 as LPCWSTR;
const RT_GROUP_ICON: LPCWSTR = 14 as LPCWSTR;
const RT_VERSION: LPCWSTR = 16 as LPCWSTR;

#[link(name = "kernel32")]
extern "system" {
    fn BeginUpdateResourceW(file: LPCWSTR, delete_existing: i32) -> HANDLE;
    fn UpdateResourceW(
        update: HANDLE,
        typ: LPCWSTR,
        name: LPCWSTR,
        lang: u16,
        data: *const c_void,
        size: u32,
    ) -> i32;
    fn EndUpdateResourceW(update: HANDLE, discard: i32) -> i32;
    fn GetLastError() -> u32;
}

fn wide(s: &str) -> Vec<u16> {
    std::ffi::OsStr::new(s).encode_wide().chain(std::iter::once(0)).collect()
}

fn u16_at(b: &[u8], off: usize) -> u16 {
    u16::from_le_bytes([b[off], b[off + 1]])
}
fn u32_at(b: &[u8], off: usize) -> u32 {
    u32::from_le_bytes([b[off], b[off + 1], b[off + 2], b[off + 3]])
}

/// 应用显示标题：应用名称 + 版本号（与启动器标题栏 / 托盘提示保持一致）
fn format_app_title(name: &str, version: &str) -> String {
    let name = name.trim();
    let name = if name.is_empty() { "xbCode" } else { name };
    let version = version.trim();
    if version.is_empty() {
        name.to_string()
    } else {
        format!("{} {}", name, version)
    }
}

/// 将 "1.2.1" 解析为四段版本号，非法片段按 0 处理
fn version_quad(version: &str) -> (u16, u16, u16, u16) {
    let mut out = [0u16; 4];
    for (i, part) in version.trim().trim_start_matches('v').split('.').take(4).enumerate() {
        out[i] = part.trim().parse::<u16>().unwrap_or(0);
    }
    (out[0], out[1], out[2], out[3])
}

fn ver_wstr(s: &str) -> Vec<u8> {
    let mut out = Vec::with_capacity(s.len() * 2 + 2);
    for u in s.encode_utf16() {
        out.extend_from_slice(&u.to_le_bytes());
    }
    out.extend_from_slice(&0u16.to_le_bytes());
    out
}

fn ver_pad4(buf: &mut Vec<u8>) {
    while buf.len() % 4 != 0 {
        buf.push(0);
    }
}

/// 组装 VS_VERSIONINFO 通用块：块头(长度/值长/类型) + 键名 + 对齐 + 值 + 对齐 + 子块
fn ver_block(key: &str, value: &[u8], value_len: u16, typ: u16, children: Vec<Vec<u8>>) -> Vec<u8> {
    let mut buf = Vec::new();
    buf.extend_from_slice(&[0u8; 6]);
    buf.extend_from_slice(&ver_wstr(key));
    ver_pad4(&mut buf);
    buf.extend_from_slice(value);
    ver_pad4(&mut buf);
    for child in children {
        buf.extend_from_slice(&child);
    }
    let len = buf.len() as u16;
    buf[0..2].copy_from_slice(&len.to_le_bytes());
    buf[2..4].copy_from_slice(&value_len.to_le_bytes());
    buf[4..6].copy_from_slice(&typ.to_le_bytes());
    buf
}

fn ver_string(key: &str, value: &str) -> Vec<u8> {
    let bytes = ver_wstr(value);
    // 文本类型 wValueLength 为 WCHAR 数（含结尾 0）
    let wlen = (value.encode_utf16().count() + 1) as u16;
    ver_block(key, &bytes, wlen, 1, Vec::new())
}

/// 构建版本信息资源：FileDescription / ProductName 写入「应用名称 + 版本号」，
/// Windows 系统通知的应用来源名称优先取 FileDescription，避免显示 launcher.exe
fn build_version_info(app_name: &str, version: &str, exe_file: &str) -> Vec<u8> {
    let title = format_app_title(app_name, version);
    let (maj, min, build, rev) = version_quad(version);
    let ver_str = format!("{}.{}.{}.{}", maj, min, build, rev);
    let ms = ((maj as u32) << 16) | min as u32;
    let ls = ((build as u32) << 16) | rev as u32;
    let mut fixed = Vec::with_capacity(52);
    fixed.extend_from_slice(&0xFEEF04BDu32.to_le_bytes());
    fixed.extend_from_slice(&0x00010000u32.to_le_bytes());
    fixed.extend_from_slice(&ms.to_le_bytes());
    fixed.extend_from_slice(&ls.to_le_bytes());
    fixed.extend_from_slice(&ms.to_le_bytes());
    fixed.extend_from_slice(&ls.to_le_bytes());
    fixed.extend_from_slice(&0x3Fu32.to_le_bytes());
    fixed.extend_from_slice(&0u32.to_le_bytes());
    fixed.extend_from_slice(&0x00040004u32.to_le_bytes());
    fixed.extend_from_slice(&1u32.to_le_bytes());
    fixed.extend_from_slice(&0u32.to_le_bytes());
    fixed.extend_from_slice(&0u32.to_le_bytes());
    fixed.extend_from_slice(&0u32.to_le_bytes());
    let stem = std::path::Path::new(exe_file)
        .file_stem()
        .and_then(|s| s.to_str())
        .unwrap_or("app");
    let strings = vec![
        ver_string("FileDescription", &title),
        ver_string("ProductName", &title),
        ver_string("FileVersion", &ver_str),
        ver_string("ProductVersion", &ver_str),
        ver_string("InternalName", stem),
        ver_string("OriginalFilename", exe_file),
    ];
    let table = ver_block("040904b0", &[], 0, 1, strings);
    let sfi = ver_block("StringFileInfo", &[], 0, 1, vec![table]);
    let trans = ver_block("Translation", &[0x09, 0x04, 0xb0, 0x04], 4, 0, Vec::new());
    let vfi = ver_block("VarFileInfo", &[], 0, 1, vec![trans]);
    ver_block("VS_VERSION_INFO", &fixed, fixed.len() as u16, 0, vec![sfi, vfi])
}

fn main() {
    let args: Vec<String> = std::env::args().collect();
    if args.len() < 3 {
        eprintln!("usage: iconpatch <target.exe> <icon.ico> [app_name] [version]");
        std::process::exit(2);
    }
    let target = &args[1];
    let ico_path = &args[2];
    let app_name = args.get(3).map(|s| s.trim()).unwrap_or("");
    let version = args.get(4).map(|s| s.trim()).unwrap_or("");
    let ico = match fs::read(ico_path) {
        Ok(v) => v,
        Err(e) => {
            eprintln!("read ico failed: {}", e);
            std::process::exit(1);
        }
    };
    if ico.len() < 6 {
        eprintln!("invalid ico");
        std::process::exit(1);
    }
    let count = u16_at(&ico, 4) as usize;
    if count == 0 || count > 64 || ico.len() < 6 + count * 16 {
        eprintln!("invalid ico entries");
        std::process::exit(1);
    }
    let target_w = wide(target);
    unsafe {
        let update = BeginUpdateResourceW(target_w.as_ptr(), 0);
        if update.is_null() {
            eprintln!("BeginUpdateResourceW failed: {}", GetLastError());
            std::process::exit(1);
        }
        // 组装 RT_GROUP_ICON 数据
        let mut group = Vec::with_capacity(6 + count * 14);
        group.extend_from_slice(&ico[0..6]);
        for i in 0..count {
            let off = 6 + i * 16;
            let width = ico[off];
            let height = ico[off + 1];
            let colors = ico[off + 2];
            let reserved = ico[off + 3];
            let planes = u16_at(&ico, off + 4);
            let bitcount = u16_at(&ico, off + 6);
            let bytes = u32_at(&ico, off + 8);
            let image_off = u32_at(&ico, off + 12) as usize;
            if image_off + bytes as usize > ico.len() || bytes == 0 {
                eprintln!("invalid ico image entry {}", i);
                EndUpdateResourceW(update, 1);
                std::process::exit(1);
            }
            let id: u16 = (i + 1) as u16;
            let data = ico[image_off..image_off + bytes as usize].to_vec();
            let ok = UpdateResourceW(update, RT_ICON, id as usize as LPCWSTR, 0, data.as_ptr() as *const c_void, bytes);
            if ok == 0 {
                eprintln!("UpdateResourceW(RT_ICON {}) failed: {}", id, GetLastError());
                EndUpdateResourceW(update, 1);
                std::process::exit(1);
            }
            group.extend_from_slice(&[width, height, colors, reserved]);
            group.extend_from_slice(&planes.to_le_bytes());
            group.extend_from_slice(&bitcount.to_le_bytes());
            group.extend_from_slice(&bytes.to_le_bytes());
            group.extend_from_slice(&id.to_le_bytes());
        }
        let ok = UpdateResourceW(
            update,
            RT_GROUP_ICON,
            1 as usize as LPCWSTR,
            0,
            group.as_ptr() as *const c_void,
            group.len() as u32,
        );
        if ok == 0 {
            eprintln!("UpdateResourceW(RT_GROUP_ICON) failed: {}", GetLastError());
            EndUpdateResourceW(update, 1);
            std::process::exit(1);
        }
        // 写入版本信息资源：系统通知的应用来源名称取 FileDescription（应用名称 + 版本号）
        if !app_name.is_empty() {
            let exe_file = std::path::Path::new(target)
                .file_name()
                .and_then(|s| s.to_str())
                .unwrap_or("app.exe")
                .to_string();
            let ver_data = build_version_info(app_name, version, &exe_file);
            let ok = UpdateResourceW(
                update,
                RT_VERSION,
                1 as usize as LPCWSTR,
                0x0409,
                ver_data.as_ptr() as *const c_void,
                ver_data.len() as u32,
            );
            if ok == 0 {
                eprintln!("UpdateResourceW(RT_VERSION) failed: {}", GetLastError());
                EndUpdateResourceW(update, 1);
                std::process::exit(1);
            }
        }
        if EndUpdateResourceW(update, 0) == 0 {
            eprintln!("EndUpdateResourceW failed: {}", GetLastError());
            std::process::exit(1);
        }
    }
    println!("ok");
}
