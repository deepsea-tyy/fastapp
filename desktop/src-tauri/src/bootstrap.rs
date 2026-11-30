//! 启动编排：ensure / check；进度事件。下载见 download，安装见 install，进程见 process。
//! 组件处理严格串行：每个组件先下载再安装，不并行。
//! IPC 侧按组件切段 spawn_blocking，完成一个再处理下一个。

use serde::Serialize;
use tauri::{AppHandle, Emitter};

use crate::download::{
    download_component, fetch_manifest, load_runtime_state, needs_update, save_runtime_state,
    ComponentSpec, InstalledComponent, RuntimeManifest, RuntimeState, COMPONENTS,
};
use crate::exec::make_cmd_executable;
use crate::install::{self, component_missing};
use crate::paths::{path_to_string, write_log, AppPaths};
use crate::process;

#[derive(Clone, Serialize, Default)]
pub struct BootstrapProgress {
    pub phase: String,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub message: Option<String>,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub component: Option<String>,
    /// pending | downloading | installing | done | failed
    #[serde(skip_serializing_if = "Option::is_none")]
    pub status: Option<String>,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub index: Option<u32>,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub count: Option<u32>,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub downloaded: Option<u64>,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub total: Option<u64>,
    /// plan 预告：待更新组件名列表（全 pending）
    #[serde(skip_serializing_if = "Option::is_none")]
    pub items: Option<Vec<String>>,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub log: Option<String>,
}

/// prepare 结果：待串行更新的组件清单。
pub struct UpdatePlan {
    pub manifest: RuntimeManifest,
    pub state: RuntimeState,
    pub items: Vec<(String, ComponentSpec)>,
}

fn emit(app: &AppHandle, paths: &AppPaths, progress: BootstrapProgress) {
    // 仅 log 字段落盘；字节进度回调不写文件，避免刷屏。
    if let Some(line) = progress.log.as_deref() {
        write_log(paths, line);
    }
    let _ = app.emit("bootstrap://progress", &progress);
}

pub fn emit_phase(app: &AppHandle, paths: &AppPaths, phase: &str, message: &str) {
    emit(
        app,
        paths,
        BootstrapProgress {
            phase: phase.into(),
            message: Some(message.into()),
            log: Some(message.into()),
            ..Default::default()
        },
    );
}

fn emit_step(
    app: &AppHandle,
    paths: &AppPaths,
    phase: &str,
    component: &str,
    status: &str,
    index: u32,
    count: u32,
    message: &str,
    downloaded: Option<u64>,
    total: Option<u64>,
    log: Option<&str>,
) {
    emit(
        app,
        paths,
        BootstrapProgress {
            phase: phase.into(),
            message: Some(message.into()),
            component: Some(component.into()),
            status: Some(status.into()),
            index: Some(index),
            count: Some(count),
            downloaded,
            total,
            log: log.map(|s| s.into()),
            ..Default::default()
        },
    );
}

/// 检查 manifest、算出待更新清单并 emit plan（全部 pending）。不下载。
pub fn prepare_runtime(app: &AppHandle, paths: &AppPaths) -> Result<UpdatePlan, String> {
    paths.ensure_dirs();
    emit_phase(app, paths, "checking", "Checking runtime");

    let (manifest_url, manifest) = fetch_manifest(paths)?;
    emit(
        app,
        paths,
        BootstrapProgress {
            phase: "checking".into(),
            message: Some("Manifest ready".into()),
            log: Some(format!("manifest {manifest_url}")),
            ..Default::default()
        },
    );

    let state = load_runtime_state(paths);

    #[cfg(dev)]
    let force_refresh = true;
    #[cfg(not(dev))]
    let force_refresh = false;

    let mut items: Vec<(String, ComponentSpec)> = Vec::new();
    for key in COMPONENTS {
        let spec = manifest
            .components
            .get(*key)
            .ok_or_else(|| format!("manifest missing {key}"))?
            .clone();
        let force = *key != "storage" && force_refresh;
        if component_missing(paths, key) || needs_update(&spec, &state, key, force) {
            items.push(((*key).to_string(), spec));
        }
    }

    if items.is_empty() {
        emit_phase(app, paths, "checking", "Up to date");
        return Ok(UpdatePlan {
            manifest,
            state,
            items,
        });
    }

    let names: Vec<String> = items.iter().map(|(n, _)| n.clone()).collect();
    emit(
        app,
        paths,
        BootstrapProgress {
            phase: "checking".into(),
            message: Some(format!("{} to update", items.len())),
            status: Some("pending".into()),
            count: Some(items.len() as u32),
            items: Some(names.clone()),
            log: Some(format!("plan: {}", names.join(", "))),
            ..Default::default()
        },
    );

    if items
        .iter()
        .any(|(n, _)| n == "fastapp" || n == "ui" || n == "tools")
    {
        process::stop(paths);
        emit_phase(app, paths, "checking", "Stopped previous service");
    }

    Ok(UpdatePlan {
        manifest,
        state,
        items,
    })
}

/// 串行更新单个组件：下载 → 安装 → 写 runtime.json → emit done。
pub fn update_one_component(
    app: &AppHandle,
    paths: &AppPaths,
    name: &str,
    spec: &ComponentSpec,
    index: u32,
    count: u32,
    state: &mut RuntimeState,
    manifest_version: &str,
) -> Result<(), String> {
    let label = format!("{name} ({index}/{count})");

    emit_step(
        app,
        paths,
        "downloading",
        name,
        "downloading",
        index,
        count,
        &format!("Download {label}"),
        Some(0),
        spec.size,
        Some(&format!("download {name}")),
    );
    let archive = download_component(paths, name, spec, |downloaded, total| {
        emit_step(
            app,
            paths,
            "downloading",
            name,
            "downloading",
            index,
            count,
            &format!("Download {label}"),
            Some(downloaded),
            total.or(spec.size),
            None,
        );
    })?;

    emit_step(
        app,
        paths,
        "installing",
        name,
        "installing",
        index,
        count,
        &format!("Install {label}"),
        None,
        None,
        Some(&format!(
            "install {name} <- {}",
            path_to_string(&archive)
        )),
    );
    install::apply_component(paths, name, &archive)?;

    state.components.insert(
        name.to_string(),
        InstalledComponent {
            version: spec.version.clone(),
            sha256: spec.sha256.clone(),
        },
    );
    state.version = manifest_version.to_string();
    save_runtime_state(paths, state)?;

    emit_step(
        app,
        paths,
        "installing",
        name,
        "done",
        index,
        count,
        &format!("Done {label}"),
        None,
        None,
        Some(&format!("installed {name}")),
    );
    Ok(())
}

pub fn emit_component_failed(
    app: &AppHandle,
    paths: &AppPaths,
    name: &str,
    index: u32,
    count: u32,
    err: &str,
) {
    emit_step(
        app,
        paths,
        "failed",
        name,
        "failed",
        index,
        count,
        err,
        None,
        None,
        Some(err),
    );
}

pub fn check_runtime(app: &AppHandle, paths: &AppPaths) -> Result<(), String> {
    emit_phase(app, paths, "checking", "Verifying components");

    if !paths.ffmpeg_binary().is_file() {
        return Err(format!(
            "ffmpeg missing: {}",
            paths.ffmpeg_binary().display()
        ));
    }
    if !paths.ffprobe_binary().is_file() {
        return Err(format!(
            "ffprobe missing: {}",
            paths.ffprobe_binary().display()
        ));
    }
    if !paths.uv_binary().is_file() {
        return Err(format!("uv missing: {}", paths.uv_binary().display()));
    }
    if !paths.fastapp_binary().is_file() {
        return Err(format!(
            "fastapp missing: {}",
            paths.fastapp_binary().display()
        ));
    }
    if !paths.storage_dir().join("fastapp.sqlite").is_file() {
        return Err(format!(
            "storage missing: {}",
            paths.storage_dir().join("fastapp.sqlite").display()
        ));
    }
    if !paths.ui_index().is_file() {
        return Err(format!("ui missing: {}", paths.ui_index().display()));
    }

    make_cmd_executable(paths);
    install::ensure_tools_writable_dirs(paths)?;
    emit_phase(app, paths, "checking", "Verified");
    Ok(())
}
