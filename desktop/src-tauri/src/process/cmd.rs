//! fastapp 子进程命令构造（仅 process 内部）。

use std::process::{Command, Stdio};

use crate::paths::AppPaths;

pub fn fastapp_cmd(paths: &AppPaths) -> Command {
    let mut cmd = Command::new(paths.fastapp_binary());
    cmd.arg("-d")
        .arg("swoole.use_shortname=Off")
        .arg("--self")
        .stdin(Stdio::null());
    #[cfg(windows)]
    {
        use std::os::windows::process::CommandExt;
        const CREATE_NO_WINDOW: u32 = 0x08000000;
        cmd.creation_flags(CREATE_NO_WINDOW);
    }
    cmd
}
