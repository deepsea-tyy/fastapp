//! 受管组件 hyperf：仅 [`super`] 调用。

use std::fs;
use std::net::TcpStream;
use std::process::{Command, Stdio};
use std::time::{Duration, Instant};

use crate::exec::make_cmd_executable;
use crate::paths::{read_log_tail, write_log, AppPaths};
use super::cmd::fastapp_cmd;

const PORT_CLOSE_TIMEOUT: Duration = Duration::from_secs(5);

/// 清 `dataDir/runtime` 内文件，保留目录树（caches/logs 等）。启前调用。
pub(super) fn clean_runtime_keep_dirs(paths: &AppPaths) {
    let runtime = paths.runtime_dir();
    let _ = fs::create_dir_all(&runtime);
    remove_files_keep_dirs(&runtime);
    write_log(paths, "runtime cleaned (dirs kept)");
}

fn remove_files_keep_dirs(dir: &std::path::Path) {
    let Ok(entries) = fs::read_dir(dir) else {
        return;
    };
    for entry in entries.flatten() {
        let path = entry.path();
        let Ok(ft) = entry.file_type() else {
            continue;
        };
        if ft.is_dir() {
            remove_files_keep_dirs(&path);
        } else {
            let _ = fs::remove_file(&path);
        }
    }
}

/// 假定调用方已 [`super::stop`]。端口仍被占 → 非本壳进程。
pub(super) fn start(paths: &AppPaths) -> Result<(), String> {
    let bin = paths.fastapp_binary();
    if !bin.is_file() {
        return Err("fastapp not installed".into());
    }
    make_cmd_executable(paths);
    assert_ports_free(paths)?;
    let log = paths.runtime_dir().join("hyperf.log");
    let log_file = fs::OpenOptions::new()
        .create(true)
        .append(true)
        .open(&log)
        .map_err(|e| e.to_string())?;
    let mut cmd = fastapp_cmd(paths);
    cmd.arg("start")
        .current_dir(&paths.root)
        .stdout(Stdio::from(log_file.try_clone().map_err(|e| e.to_string())?))
        .stderr(Stdio::from(log_file));
    let mut child = cmd.spawn().map_err(|e| e.to_string())?;
    write_log(paths, "hyperf start spawned");
    std::thread::sleep(Duration::from_millis(500));
    if let Ok(Some(status)) = child.try_wait() {
        return Err(hyperf_exit_error(paths, &format!("exit={status}")));
    }
    Ok(())
}

/// graceful → pid → 本组件端口。换装须先 stop，勿运行中覆盖 SFX。
pub(super) fn stop(paths: &AppPaths) {
    graceful_stop(paths);
    kill_from_pid_file(paths);
    if any_port_open(paths) {
        kill_port_listeners(paths);
    }
    wait_ports_closed(paths);
    let pid_file = paths.runtime_dir().join("hyperf.pid");
    let _ = fs::remove_file(pid_file);
    if any_port_open(paths) {
        let ports = paths.app_ports();
        write_log(
            paths,
            &format!(
                "hyperf stop warning: ports {} / {} still open",
                ports[0], ports[1]
            ),
        );
    } else {
        write_log(paths, "hyperf stopped");
    }
}

pub(super) fn wait_ready(paths: &AppPaths, max_sec: u64) -> Result<(), String> {
    let port = paths.app_port();
    let start = Instant::now();
    let mut tcp_ok = false;
    while start.elapsed().as_secs() < max_sec {
        if !tcp_ok {
            if tcp_open(port) {
                tcp_ok = true;
                write_log(paths, &format!("hyperf tcp ready :{port}"));
            }
        } else if http_health_ready(port) {
            write_log(paths, &format!("hyperf health ready :{port}"));
            return Ok(());
        }
        std::thread::sleep(Duration::from_secs(1));
    }
    if !tcp_ok {
        return Err(hyperf_timeout_error(paths, port));
    }
    Err(hyperf_health_timeout_error(paths, port))
}

fn http_health_ready(port: u16) -> bool {
    let url = format!("http://127.0.0.1:{port}/health");
    let Ok(resp) = ureq::get(&url)
        .timeout(Duration::from_secs(2))
        .call()
    else {
        return false;
    };
    let Ok(body) = resp.into_string() else {
        return false;
    };
    let Ok(value) = serde_json::from_str::<serde_json::Value>(&body) else {
        return false;
    };
    value
        .get("status")
        .and_then(|s| s.as_str())
        .map(|s| s == "ready")
        .unwrap_or(false)
}

fn assert_ports_free(paths: &AppPaths) -> Result<(), String> {
    if !any_port_open(paths) {
        return Ok(());
    }
    let ports = paths.app_ports();
    Err(format!(
        "Ports {} / {} are in use (not this shell's fastapp). Free them and retry. Logs: AppData logs/desktop.log and runtime/hyperf.log",
        ports[0], ports[1]
    ))
}

fn graceful_stop(paths: &AppPaths) {
    let bin = paths.fastapp_binary();
    if !bin.is_file() {
        return;
    }
    let mut cmd = fastapp_cmd(paths);
    cmd.arg("stop")
        .current_dir(&paths.root)
        .stdout(Stdio::null())
        .stderr(Stdio::null());
    let Ok(mut child) = cmd.spawn() else {
        return;
    };
    const STOP_TIMEOUT: Duration = Duration::from_secs(3);
    let start = Instant::now();
    loop {
        match child.try_wait() {
            Ok(Some(_)) => return,
            Ok(None) if start.elapsed() < STOP_TIMEOUT => {
                std::thread::sleep(Duration::from_millis(100));
            }
            _ => {
                let _ = child.kill();
                let _ = child.wait();
                write_log(paths, "hyperf stop timed out, forcing");
                return;
            }
        }
    }
}

fn kill_from_pid_file(paths: &AppPaths) {
    let pid_file = paths.runtime_dir().join("hyperf.pid");
    if !pid_file.is_file() {
        return;
    }
    if let Ok(pid_s) = fs::read_to_string(&pid_file) {
        if let Ok(pid) = pid_s.trim().parse::<i32>() {
            kill_pid(pid, false);
            std::thread::sleep(Duration::from_millis(300));
            if process_alive(pid) {
                kill_pid(pid, true);
            }
        }
    }
}

/// 只杀本壳 fastapp 相关监听；其它占用者不动（空壳只管自己的组件）。
fn kill_port_listeners(paths: &AppPaths) {
    for port in paths.app_ports() {
        for pid in pids_on_port(port) {
            if is_own_process(pid, paths) {
                kill_pid(pid, false);
            }
        }
    }
    std::thread::sleep(Duration::from_millis(300));
    for port in paths.app_ports() {
        if tcp_open(port) {
            for pid in pids_on_port(port) {
                if is_own_process(pid, paths) {
                    kill_pid(pid, true);
                }
            }
        }
    }
}

fn is_own_process(pid: i32, paths: &AppPaths) -> bool {
    let bin = paths.fastapp_binary();
    let bin_s = bin.to_string_lossy();
    #[cfg(unix)]
    {
        let Ok(o) = Command::new("ps")
            .args(["-p", &pid.to_string(), "-o", "args="])
            .output()
        else {
            return false;
        };
        let args = String::from_utf8_lossy(&o.stdout);
        args.contains(bin_s.as_ref())
            || (args.contains("fastapp") && args.contains("--self"))
    }
    #[cfg(windows)]
    {
        let Ok(o) = Command::new("wmic")
            .args([
                "process",
                "where",
                &format!("ProcessId={pid}"),
                "get",
                "CommandLine",
                "/value",
            ])
            .output()
        else {
            return false;
        };
        let args = String::from_utf8_lossy(&o.stdout);
        args.contains(bin_s.as_ref())
            || (args.to_ascii_lowercase().contains("fastapp") && args.contains("--self"))
    }
}

fn wait_ports_closed(paths: &AppPaths) {
    let start = Instant::now();
    while start.elapsed() < PORT_CLOSE_TIMEOUT {
        if !any_port_open(paths) {
            return;
        }
        std::thread::sleep(Duration::from_millis(200));
    }
}

fn any_port_open(paths: &AppPaths) -> bool {
    paths.app_ports().iter().any(|&p| tcp_open(p))
}

fn process_alive(pid: i32) -> bool {
    #[cfg(unix)]
    {
        Command::new("kill")
            .args(["-0", &pid.to_string()])
            .status()
            .map(|s| s.success())
            .unwrap_or(false)
    }
    #[cfg(windows)]
    {
        Command::new("tasklist")
            .args(["/FI", &format!("PID eq {pid}")])
            .output()
            .map(|o| {
                let out = String::from_utf8_lossy(&o.stdout);
                out.contains(&pid.to_string())
            })
            .unwrap_or(false)
    }
}

fn pids_on_port(port: u16) -> Vec<i32> {
    #[cfg(unix)]
    {
        let output = Command::new("lsof")
            .args(["-ti", &format!(":{port}")])
            .output();
        match output {
            Ok(o) if o.status.success() => String::from_utf8_lossy(&o.stdout)
                .lines()
                .filter_map(|line| line.trim().parse::<i32>().ok())
                .collect(),
            _ => Vec::new(),
        }
    }
    #[cfg(windows)]
    {
        let output = Command::new("netstat")
            .args(["-ano"])
            .output();
        let Ok(o) = output else {
            return Vec::new();
        };
        let text = String::from_utf8_lossy(&o.stdout);
        let needle = format!(":{port}");
        let mut pids = Vec::new();
        for line in text.lines() {
            if !line.contains("LISTENING") || !line.contains(&needle) {
                continue;
            }
            if let Some(pid_s) = line.split_whitespace().last() {
                if let Ok(pid) = pid_s.parse::<i32>() {
                    if pid > 0 {
                        pids.push(pid);
                    }
                }
            }
        }
        pids.sort_unstable();
        pids.dedup();
        pids
    }
}

fn hyperf_log_path(paths: &AppPaths) -> std::path::PathBuf {
    paths.runtime_dir().join("hyperf.log")
}

fn hyperf_exit_error(paths: &AppPaths, reason: &str) -> String {
    let log_path = hyperf_log_path(paths);
    let tail = read_log_tail(paths, "hyperf", 20);
    format!(
        "Hyperf exited ({reason}). Log: {}\n{tail}",
        log_path.display()
    )
}

fn hyperf_timeout_error(paths: &AppPaths, port: u16) -> String {
    let log_path = hyperf_log_path(paths);
    let tail = read_log_tail(paths, "hyperf", 20);
    format!(
        "Hyperf :{port} start timed out. Log: {}\n{tail}",
        log_path.display()
    )
}

fn hyperf_health_timeout_error(paths: &AppPaths, port: u16) -> String {
    let log_path = hyperf_log_path(paths);
    let tail = read_log_tail(paths, "hyperf", 20);
    format!(
        "Hyperf :{port} /health not ready. Log: {}\n{tail}",
        log_path.display()
    )
}

fn tcp_open(port: u16) -> bool {
    TcpStream::connect_timeout(
        &format!("127.0.0.1:{port}").parse().unwrap(),
        Duration::from_millis(500),
    )
    .is_ok()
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
