//! 组件安装：7z 解压、staging 替换、storage seed。不含下载、不含进程启停。

use std::fs;
use std::path::{Path, PathBuf};

use sevenz_rust2::{default_entry_extract_fn, decompress_file, decompress_file_with_extract_fn};

use crate::desktop_conf;
use crate::exec::{ensure_unix_executable, make_dir_binaries_executable};
use crate::paths::{write_log, AppPaths};

pub fn apply_component(paths: &AppPaths, name: &str, archive: &Path) -> Result<(), String> {
    match name {
        "cmd" => {
            install_dir_from_7z(paths, archive, &paths.cmd, |dir| {
                // 7z 解压不保 unix +x：在 staging 上先补权限再校验
                make_dir_binaries_executable(dir);
                if paths_ffmpeg_in(dir).is_file()
                    && paths_ffprobe_in(dir).is_file()
                    && paths_uv_in(dir).is_file()
                {
                    Ok(())
                } else {
                    Err("cmd staging missing ffmpeg/ffprobe/uv".into())
                }
            })?;
            make_dir_binaries_executable(&paths.cmd);
            let _ = fs::remove_file(archive);
            Ok(())
        }
        "fastapp" => {
            extract_fastapp_7z(paths, archive)?;
            ensure_unix_executable(&paths.fastapp_binary());
            Ok(())
        }
        "ui" => {
            install_dir_from_7z(paths, archive, &paths.ui, |dir| {
                if dir.join("index.html").is_file() {
                    Ok(())
                } else {
                    Err("ui staging missing index.html".into())
                }
            })?;
            let _ = fs::remove_file(archive);
            Ok(())
        }
        "tools" => {
            install_dir_from_7z(paths, archive, &paths.tools, |dir| {
                if dir.is_dir() && !dir_is_empty(dir) {
                    Ok(())
                } else {
                    Err("tools staging is empty".into())
                }
            })?;
            ensure_tools_env(paths)?;
            let _ = fs::remove_file(archive);
            Ok(())
        }
        "storage" => {
            extract_7z_to_dir(archive, &paths.storage_dir(), true)?;
            fs::create_dir_all(paths.storage_dir().join("uploads")).map_err(|e| e.to_string())?;
            let _ = fs::remove_file(archive);
            write_log(paths, "storage seed done");
            Ok(())
        }
        _ => Err(format!("unknown component: {name}")),
    }
}

pub fn component_missing(paths: &AppPaths, key: &str) -> bool {
    match key {
        "cmd" => {
            !paths.ffmpeg_binary().is_file()
                || !paths.ffprobe_binary().is_file()
                || !paths.uv_binary().is_file()
        }
        "fastapp" => !paths.fastapp_binary().is_file(),
        "ui" => !paths.ui_index().is_file(),
        "tools" => !paths.tools.is_dir() || dir_is_empty(&paths.tools),
        "storage" => !paths.storage_dir().join("fastapp.sqlite").is_file(),
        _ => true,
    }
}

/// 补齐 tools 可写目录（logs / models / runtime / out）并 chmod 0755。
pub fn ensure_tools_writable_dirs(paths: &AppPaths) -> Result<(), String> {
    if !paths.tools.is_dir() {
        return Ok(());
    }
    ensure_dir_writable(&paths.tools);
    for dir in [
        paths.tools.join("logs"),
        paths.tools.join("models"),
        paths.tools.join("runtime"),
        paths.tools.join("blender").join("out"),
        paths.tools.join("inferkit").join("out"),
    ] {
        fs::create_dir_all(&dir).map_err(|e| format!("failed to create {}: {e}", dir.display()))?;
        ensure_dir_writable(&dir);
    }
    Ok(())
}

fn ensure_dir_writable(path: &Path) {
    #[cfg(unix)]
    {
        use std::os::unix::fs::PermissionsExt;
        if let Ok(meta) = fs::metadata(path) {
            let mut perm = meta.permissions();
            perm.set_mode(0o755);
            let _ = fs::set_permissions(path, perm);
        }
    }
    #[cfg(not(unix))]
    {
        let _ = path;
    }
}

/// tools/.env：`uv`/`ffmpeg` → `/cmd`；`MODEL_PKG_BASE` ← `modelPkgBase`（空=不写/清掉走 HF）。
pub fn ensure_tools_env(paths: &AppPaths) -> Result<(), String> {
    if !paths.tools.is_dir() {
        return Ok(());
    }
    let env_path = paths.tools.join(".env");
    let existing = if env_path.is_file() {
        fs::read_to_string(&env_path).unwrap_or_default()
    } else {
        String::new()
    };
    let model_pkg_base = desktop_conf::model_pkg_base();
    let next = if model_pkg_base.is_empty() {
        remove_env_key(
            &upsert_env_keys(
                &existing,
                &[("uv", "/cmd"), ("ffmpeg", "/cmd"), ("BIND_HOST", "127.0.0.1")],
            ),
            "MODEL_PKG_BASE",
        )
    } else {
        upsert_env_keys(
            &existing,
            &[
                ("uv", "/cmd"),
                ("ffmpeg", "/cmd"),
                ("BIND_HOST", "127.0.0.1"),
                ("MODEL_PKG_BASE", &model_pkg_base),
            ],
        )
    };
    if next != existing {
        fs::write(&env_path, next).map_err(|e| e.to_string())?;
        write_log(
            paths,
            &format!(
                "tools .env: uv=/cmd ffmpeg=/cmd MODEL_PKG_BASE={}",
                if model_pkg_base.is_empty() {
                    "(unset)"
                } else {
                    &model_pkg_base
                }
            ),
        );
    }
    Ok(())
}

fn upsert_env_keys(content: &str, pairs: &[(&str, &str)]) -> String {
    let mut lines: Vec<String> = if content.is_empty() {
        Vec::new()
    } else {
        content.lines().map(|l| l.to_string()).collect()
    };
    for &(key, value) in pairs {
        let prefix = format!("{key}=");
        let mut found = false;
        for line in &mut lines {
            let trimmed = line.trim();
            if trimmed.starts_with('#') {
                continue;
            }
            if trimmed.starts_with(&prefix) || trimmed == key {
                *line = format!("{key}={value}");
                found = true;
                break;
            }
        }
        if !found {
            lines.push(format!("{key}={value}"));
        }
    }
    env_lines_to_string(lines)
}

fn remove_env_key(content: &str, key: &str) -> String {
    let prefix = format!("{key}=");
    let lines: Vec<String> = content
        .lines()
        .filter(|line| {
            let trimmed = line.trim();
            if trimmed.starts_with('#') {
                return true;
            }
            !(trimmed.starts_with(&prefix) || trimmed == key)
        })
        .map(|l| l.to_string())
        .collect();
    env_lines_to_string(lines)
}

fn env_lines_to_string(lines: Vec<String>) -> String {
    let mut out = lines.join("\n");
    if !out.is_empty() && !out.ends_with('\n') {
        out.push('\n');
    }
    out
}

/// 解到 staging → 校验 → 替换正式目录；失败保留旧目录。
fn install_dir_from_7z<F>(
    paths: &AppPaths,
    archive: &Path,
    dest: &Path,
    verify: F,
) -> Result<(), String>
where
    F: FnOnce(&Path) -> Result<(), String>,
{
    let staging = sibling_path(dest, ".staging");
    let backup = sibling_path(dest, ".old");
    let _ = fs::remove_dir_all(&staging);
    let _ = fs::remove_dir_all(&backup);

    extract_7z_to_dir(archive, &staging, false)?;
    if let Err(e) = verify(&staging) {
        let _ = fs::remove_dir_all(&staging);
        return Err(e);
    }

    if dest.exists() {
        fs::rename(dest, &backup).map_err(|e| {
            let _ = fs::remove_dir_all(&staging);
            format!("failed to back up old directory: {e}")
        })?;
    }

    if let Err(e) = fs::rename(&staging, dest) {
        if backup.exists() {
            let _ = fs::rename(&backup, dest);
        }
        let _ = fs::remove_dir_all(&staging);
        return Err(format!("failed to switch directory: {e}"));
    }

    let _ = fs::remove_dir_all(&backup);
    write_log(paths, &format!("install dir ok: {}", dest.display()));
    Ok(())
}

fn sibling_path(path: &Path, suffix: &str) -> PathBuf {
    let name = path
        .file_name()
        .map(|s| s.to_string_lossy().into_owned())
        .unwrap_or_else(|| "component".into());
    path.with_file_name(format!("{name}{suffix}"))
}

fn extract_7z_to_dir(archive: &Path, dest: &Path, only_missing: bool) -> Result<(), String> {
    fs::create_dir_all(dest).map_err(|e| e.to_string())?;
    if !only_missing {
        decompress_file(archive, dest).map_err(|e| format!("7z extract failed: {e}"))?;
        return Ok(());
    }

    decompress_file_with_extract_fn(archive, dest, |entry, reader, out| {
        if !entry.is_directory() && out.is_file() {
            // 跳过已有文件：排空 reader
            let mut sink = std::io::sink();
            let _ = std::io::copy(reader, &mut sink);
            return Ok(true);
        }
        default_entry_extract_fn(entry, reader, out)
    })
    .map_err(|e| format!("7z extract failed: {e}"))
}

/// fastapp.7z 解到临时目录后扁平落到 dataDir 根（文件名即二进制）。
fn extract_fastapp_7z(paths: &AppPaths, archive: &Path) -> Result<(), String> {
    let staging = paths.root.join(".fastapp.staging");
    let _ = fs::remove_dir_all(&staging);
    fs::create_dir_all(&staging).map_err(|e| e.to_string())?;
    decompress_file(archive, &staging).map_err(|e| format!("fastapp 7z extract failed: {e}"))?;

    for entry in fs::read_dir(&staging).map_err(|e| e.to_string())? {
        let entry = entry.map_err(|e| e.to_string())?;
        let from = entry.path();
        if from.is_dir() {
            continue;
        }
        let base = entry.file_name();
        let dest = paths.root.join(&base);
        let tmp = dest.with_extension("new");
        fs::copy(&from, &tmp).map_err(|e| e.to_string())?;
        #[cfg(windows)]
        {
            if dest.exists() {
                fs::remove_file(&dest).map_err(|e| e.to_string())?;
            }
        }
        fs::rename(&tmp, &dest).map_err(|e| e.to_string())?;
    }

    let _ = fs::remove_dir_all(&staging);
    fs::remove_file(archive).map_err(|e| e.to_string())?;
    write_log(paths, "extract fastapp.7z done");
    Ok(())
}

fn paths_ffmpeg_in(dir: &Path) -> PathBuf {
    let bin = dir.join("ffmpeg");
    if bin.is_file() {
        return bin;
    }
    #[cfg(windows)]
    {
        let exe = dir.join("ffmpeg.exe");
        if exe.is_file() {
            return exe;
        }
    }
    bin
}

fn paths_ffprobe_in(dir: &Path) -> PathBuf {
    let bin = dir.join("ffprobe");
    if bin.is_file() {
        return bin;
    }
    #[cfg(windows)]
    {
        let exe = dir.join("ffprobe.exe");
        if exe.is_file() {
            return exe;
        }
    }
    bin
}

fn paths_uv_in(dir: &Path) -> PathBuf {
    let bin = dir.join("uv");
    if bin.is_file() {
        return bin;
    }
    #[cfg(windows)]
    {
        let exe = dir.join("uv.exe");
        if exe.is_file() {
            return exe;
        }
    }
    bin
}

fn dir_is_empty(path: &Path) -> bool {
    fs::read_dir(path)
        .map(|mut it| it.next().is_none())
        .unwrap_or(true)
}
