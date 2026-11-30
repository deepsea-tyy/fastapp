//! 空壳进程生命周期（唯一入口）。
//!
//! ```text
//! start  stop → 起组件 → wait_ready
//! stop   关本壳受管组件（启前清过期 / 换装前 / 退出）
//! ```
//!
//! 受管：仅 `hyperf`（AppData/fastapp）。不管 tools / inferkit / blender。  
//! 安装与下载不在此。

mod cmd;
mod hyperf;

use std::sync::atomic::{AtomicBool, Ordering};

use crate::paths::{write_log, AppPaths};

static STOPPING: AtomicBool = AtomicBool::new(false);

/// 启动：先 stop 清过期 → 清 runtime 文件（留目录）→ 起 Hyperf 并等就绪。
pub fn start(paths: &AppPaths) -> Result<(), String> {
    stop(paths);
    hyperf::clean_runtime_keep_dirs(paths);
    hyperf::start(paths)?;
    hyperf::wait_ready(paths, 60)?;
    write_log(paths, "process start ready");
    Ok(())
}

/// 停止本壳 Hyperf；幂等。启前 / 换装前 / Exit / trap 共用。
pub fn stop(paths: &AppPaths) {
    if STOPPING.swap(true, Ordering::SeqCst) {
        return;
    }
    hyperf::stop(paths);
    STOPPING.store(false, Ordering::SeqCst);
}
