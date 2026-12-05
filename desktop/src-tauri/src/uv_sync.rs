//! 壳独占：tools 就绪后异步 `uv sync`。不阻塞启动；标题仅写 sync 进度/失败。
//! ⊥ install / process / bootstrap；Python 不显式 `uv sync`、不读完成标记。

use std::fs;
use std::io::{BufRead, BufReader, Read};
use std::path::{Path, PathBuf};
use std::process::{Command, Stdio};
use std::sync::atomic::{AtomicBool, AtomicU32, Ordering};
use std::thread;
use std::time::{Duration, Instant};

use serde::{Deserialize, Serialize};
use sha2::{Digest, Sha256};
use tauri::{AppHandle, Manager};

use crate::paths::{write_log, AppPaths};

static SYNC_RUNNING: AtomicBool = AtomicBool::new(false);
static SYNC_CHILD_PID: AtomicU32 = AtomicU32::new(0);

#[derive(Serialize, Deserialize)]
struct SyncStamp {
    profile: String,
    source_sha256: String,
}

fn profile() -> &'static str {
    #[cfg(target_os = "macos")]
    {
        "mlx"
    }
    #[cfg(target_os = "windows")]
    {
        "cuda"
    }
    #[cfg(not(any(target_os = "macos", target_os = "windows")))]
    {
        "mlx"
    }
}

fn source_pyproject(paths: &AppPaths) -> PathBuf {
    paths
        .tools
        .join(format!("pyproject.{}.toml", profile()))
}

fn stamp_path(paths: &AppPaths) -> PathBuf {
    paths.tools.join("runtime").join("uv_sync.json")
}

fn venv_dir(paths: &AppPaths) -> PathBuf {
    paths.tools.join(".venv")
}

fn file_sha256(path: &Path) -> Result<String, String> {
    let bytes = fs::read(path).map_err(|e| format!("read {}: {e}", path.display()))?;
    let mut hasher = Sha256::new();
    hasher.update(&bytes);
    Ok(hex::encode(hasher.finalize()))
}

fn load_stamp(paths: &AppPaths) -> Option<SyncStamp> {
    let raw = fs::read_to_string(stamp_path(paths)).ok()?;
    serde_json::from_str(&raw).ok()
}

fn write_stamp(paths: &AppPaths, stamp: &SyncStamp) -> Result<(), String> {
    let dir = paths.tools.join("runtime");
    fs::create_dir_all(&dir).map_err(|e| format!("create runtime: {e}"))?;
    let body = serde_json::to_string_pretty(stamp).map_err(|e| e.to_string())?;
    fs::write(stamp_path(paths), body).map_err(|e| format!("write stamp: {e}"))
}

/// 本模块自检：不调用 install::component_missing。
fn ready(paths: &AppPaths) -> bool {
    paths.uv_binary().is_file() && source_pyproject(paths).is_file()
}

fn is_done(paths: &AppPaths) -> bool {
    if !ready(paths) || !venv_dir(paths).is_dir() {
        return false;
    }
    let Ok(sha) = file_sha256(&source_pyproject(paths)) else {
        return false;
    };
    let Some(stamp) = load_stamp(paths) else {
        return false;
    };
    stamp.profile == profile() && stamp.source_sha256 == sha
}

fn set_title(app: &AppHandle, title: &str) {
    if let Some(w) = app.get_webview_window("main") {
        let _ = w.set_title(title);
    }
}

fn truncate(s: &str, max: usize) -> String {
    let mut out: String = s.chars().take(max).collect();
    if s.chars().count() > max {
        out.push('…');
    }
    out
}

#[derive(Default)]
struct SyncProgress {
    total: usize,
    installed: usize,
    current: String,
}

/// 解析 uv 输出行，返回该行携带的包名；只认 `+ pkg` 行，计数单一来源避免相互干扰。
fn parse_installed_package(line: &str) -> Option<&str> {
    let rest = line.trim().strip_prefix('+')?.trim();
    let name = rest
        .split(|c: char| c.is_whitespace() || c == '=' || c == '@' || c == '(' || c == ')')
        .next()
        .unwrap_or("");
    if name.is_empty() {
        None
    } else {
        Some(name)
    }
}

/// 从 `Resolved N packages` 提取总数。
fn parse_total(line: &str) -> Option<usize> {
    line.trim()
        .strip_prefix("Resolved ")?
        .split_whitespace()
        .next()
        .and_then(|s| s.parse().ok())
}

/// 标题只写当前包名 + 已安装/总数，不输出 uv 原始整行。
fn sync_title(p: &SyncProgress) -> String {
    let count = if p.total > 0 {
        format!("{}/{}", p.installed, p.total)
    } else {
        p.installed.to_string()
    };
    if p.current.is_empty() {
        format!("uv sync: {count}")
    } else {
        format!("uv sync: {} ({count})", truncate(&p.current, 24))
    }
}

/// 退出时杀正在跑的 `uv sync`，避免孤儿继续写 `AppData/tools`。
/// 与 `process::stop` 同在退出路径调用；未在跑则无操作。
pub fn stop() {
    let pid = SYNC_CHILD_PID.swap(0, Ordering::SeqCst);
    if pid == 0 {
        return;
    }
    kill_pid(pid as i32, false);
    thread::sleep(Duration::from_millis(300));
    if SYNC_RUNNING.load(Ordering::SeqCst) {
        kill_pid(pid as i32, true);
    }
}

/// 非阻塞：需要则后台跑 sync；已完成或已在跑则立刻返回。
pub fn spawn_if_needed(app: &AppHandle) {
    let paths = AppPaths::resolve();
    if !ready(&paths) {
        write_log(&paths, "uv_sync skip: tools/uv not ready");
        return;
    }
    if is_done(&paths) {
        write_log(&paths, "uv_sync skip: already done");
        return;
    }
    if SYNC_RUNNING
        .compare_exchange(false, true, Ordering::SeqCst, Ordering::SeqCst)
        .is_err()
    {
        write_log(&paths, "uv_sync skip: already running");
        return;
    }

    let app = app.clone();
    thread::spawn(move || {
        let paths = AppPaths::resolve();
        let result = run_sync(&app, &paths);
        SYNC_RUNNING.store(false, Ordering::SeqCst);
        match result {
            Ok(()) => {
                write_log(&paths, "uv_sync done");
                set_title(&app, "");
            }
            Err(err) => {
                write_log(&paths, &format!("uv_sync failed: {err}"));
                set_title(&app, &format!("uv sync failed: {}", truncate(&err, 80)));
            }
        }
    });
}

fn run_sync(app: &AppHandle, paths: &AppPaths) -> Result<(), String> {
    let prof = profile();
    let src = source_pyproject(paths);
    let src_name = src
        .file_name()
        .and_then(|s| s.to_str())
        .unwrap_or("pyproject.toml");
    let sha = file_sha256(&src)?;

    let dest = paths.tools.join("pyproject.toml");
    fs::copy(&src, &dest).map_err(|e| format!("cp {src_name} → pyproject.toml: {e}"))?;
    write_log(paths, &format!("uv_sync: cp {src_name} ({prof})"));

    set_title(app, "uv sync…");

    let mut cmd = Command::new(paths.uv_binary());
    cmd.arg("sync")
        .current_dir(&paths.tools)
        .stdin(Stdio::null())
        .stdout(Stdio::null())
        .stderr(Stdio::piped());
    #[cfg(windows)]
    {
        use std::os::windows::process::CommandExt;
        const CREATE_NO_WINDOW: u32 = 0x08000000;
        cmd.creation_flags(CREATE_NO_WINDOW);
    }

    let mut child = cmd.spawn().map_err(|e| format!("spawn uv sync: {e}"))?;
    SYNC_CHILD_PID.store(child.id(), Ordering::SeqCst);
    let stderr = child.stderr.take();
    let app_err = app.clone();
    let t_err = thread::spawn(move || pipe_progress(stderr, &app_err));

    let status = child.wait().map_err(|e| format!("wait uv sync: {e}"))?;
    SYNC_CHILD_PID.store(0, Ordering::SeqCst);
    let _ = t_err.join();

    if !status.success() {
        return Err(format!("uv sync exit {}", status.code().unwrap_or(-1)));
    }
    if !venv_dir(paths).is_dir() {
        return Err(".venv missing after uv sync".into());
    }

    write_stamp(
        paths,
        &SyncStamp {
            profile: prof.to_string(),
            source_sha256: sha,
        },
    )
}

fn pipe_progress<R: Read>(stream: Option<R>, app: &AppHandle) {
    let Some(stream) = stream else {
        return;
    };
    let mut p = SyncProgress::default();
    let mut last = Instant::now();
    for line in BufReader::new(stream).lines().flatten() {
        if let Some(total) = parse_total(&line) {
            p.total = total;
        } else if let Some(name) = parse_installed_package(&line) {
            p.current = name.to_string();
            p.installed += 1;
        } else {
            continue;
        }
        if last.elapsed() < Duration::from_millis(400) {
            continue;
        }
        last = Instant::now();
        set_title(app, &sync_title(&p));
    }
}

fn kill_pid(pid: i32, force: bool) {
    #[cfg(unix)]
    {
        use std::process::Stdio;
        let sig = if force { "-KILL" } else { "-TERM" };
        let _ = Command::new("kill")
            .args([sig, &pid.to_string()])
            .stdin(Stdio::null())
            .stdout(Stdio::null())
            .stderr(Stdio::null())
            .status();
    }
    #[cfg(windows)]
    {
        use std::process::Stdio;
        let mut cmd = Command::new("taskkill");
        cmd.args(["/PID", &pid.to_string()]);
        if force {
            cmd.arg("/F");
        }
        let _ = cmd
            .stdin(Stdio::null())
            .stdout(Stdio::null())
            .stderr(Stdio::null())
            .status();
    }
}
