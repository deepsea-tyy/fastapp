use std::fs;
use std::path::Path;
use std::process::{Command, Stdio};

use crate::paths::AppPaths;

/// 解压 7z 后 unix 常丢 +x；对单个文件强制 0755，并清 mac quarantine。
pub fn ensure_unix_executable(path: &Path) {
    #[cfg(unix)]
    {
        use std::os::unix::fs::PermissionsExt;
        if !path.is_file() {
            return;
        }
        if let Ok(meta) = fs::metadata(path) {
            let mut perm = meta.permissions();
            perm.set_mode(0o755);
            let _ = fs::set_permissions(path, perm);
        }
        #[cfg(target_os = "macos")]
        {
            let _ = Command::new("xattr")
                .args(["-d", "com.apple.quarantine"])
                .arg(path)
                .stdin(Stdio::null())
                .stdout(Stdio::null())
                .stderr(Stdio::null())
                .status();
        }
    }
    #[cfg(not(unix))]
    {
        let _ = path;
    }
}

/// 目录内所有普通文件置可执行（cmd/ 下 ffmpeg、ffprobe、uv 等）。
pub fn make_dir_binaries_executable(dir: &Path) {
    #[cfg(unix)]
    {
        let Ok(entries) = fs::read_dir(dir) else {
            return;
        };
        for entry in entries.flatten() {
            let p = entry.path();
            if p.is_file() {
                ensure_unix_executable(&p);
            }
        }
    }
    #[cfg(not(unix))]
    {
        let _ = dir;
    }
}

/// AppData：cmd/ 全量 + fastapp 二进制。
pub fn make_cmd_executable(paths: &AppPaths) {
    make_dir_binaries_executable(&paths.cmd);
    ensure_unix_executable(&paths.fastapp_binary());
}
