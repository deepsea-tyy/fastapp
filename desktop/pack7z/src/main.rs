//! 将目录内容打成 7z（归档根 = 目录内文件，无多余一层目录名）。
//! usage: pack7z <src_dir> <out.7z>
//! 仅 B 包使用；crate 独立于 src-tauri，禁止挂进壳。

use std::env;
use std::path::Path;
use std::process::ExitCode;

fn main() -> ExitCode {
    let mut args = env::args().skip(1);
    let Some(src) = args.next() else {
        eprintln!("usage: pack7z <src_dir> <out.7z>");
        return ExitCode::from(2);
    };
    let Some(dest) = args.next() else {
        eprintln!("usage: pack7z <src_dir> <out.7z>");
        return ExitCode::from(2);
    };
    if args.next().is_some() {
        eprintln!("usage: pack7z <src_dir> <out.7z>");
        return ExitCode::from(2);
    }

    let src = Path::new(&src);
    let dest = Path::new(&dest);
    if !src.is_dir() {
        eprintln!("源不是目录: {}", src.display());
        return ExitCode::from(1);
    }

    if let Some(parent) = dest.parent() {
        if !parent.as_os_str().is_empty() {
            if let Err(e) = std::fs::create_dir_all(parent) {
                eprintln!("创建输出目录失败: {e}");
                return ExitCode::from(1);
            }
        }
    }
    let _ = std::fs::remove_file(dest);

    match sevenz_rust2::compress_to_path(src, dest) {
        Ok(()) => {
            eprintln!("packed {} <- {}", dest.display(), src.display());
            ExitCode::SUCCESS
        }
        Err(e) => {
            eprintln!("7z 打包失败: {e}");
            ExitCode::from(1)
        }
    }
}
