//! Tauri IPC：薄封装。业务在 bootstrap / process。
//! ensure / check / start 为 async；重活按组件切段 spawn_blocking。

use serde::Serialize;
use tauri::{AppHandle, Manager, Url};

use crate::bootstrap;
use crate::paths::{path_to_string, write_log, AppPaths};
use crate::process;

#[derive(Serialize)]
pub struct AppPathsDto {
    pub root: String,
    pub download: String,
    pub desktop_log: String,
    pub hyperf_log: String,
}

#[tauri::command]
pub fn get_app_paths() -> AppPathsDto {
    let p = AppPaths::resolve();
    AppPathsDto {
        root: path_to_string(&p.root),
        download: path_to_string(&p.download_dir()),
        desktop_log: path_to_string(&p.logs.join("desktop.log")),
        hyperf_log: path_to_string(&p.runtime_dir().join("hyperf.log")),
    }
}

#[tauri::command]
pub async fn ensure_runtime(app: AppHandle) -> Result<(), String> {
    let app_prep = app.clone();
    let plan = tauri::async_runtime::spawn_blocking(move || {
        let p = AppPaths::resolve();
        bootstrap::prepare_runtime(&app_prep, &p)
    })
    .await
    .map_err(|e| format!("ensure prepare join: {e}"))??;

    if plan.items.is_empty() {
        return Ok(());
    }

    let count = plan.items.len() as u32;
    let manifest_version = plan.manifest.version.clone();
    let mut state = plan.state;

    for (i, (name, spec)) in plan.items.into_iter().enumerate() {
        let index = (i as u32) + 1;
        let app_one = app.clone();
        let version = manifest_version.clone();
        let result = tauri::async_runtime::spawn_blocking(move || {
            let p = AppPaths::resolve();
            let mut st = state;
            let r = bootstrap::update_one_component(
                &app_one,
                &p,
                &name,
                &spec,
                index,
                count,
                &mut st,
                &version,
            );
            if let Err(ref err) = r {
                bootstrap::emit_component_failed(&app_one, &p, &name, index, count, err);
            }
            r.map(|_| st)
        })
        .await
        .map_err(|e| format!("ensure component join: {e}"))?;

        match result {
            Ok(next_state) => {
                state = next_state;
            }
            Err(e) => return Err(e),
        }
    }

    let app_done = app.clone();
    tauri::async_runtime::spawn_blocking(move || {
        let p = AppPaths::resolve();
        bootstrap::emit_phase(&app_done, &p, "installing", "Components installed");
    })
    .await
    .map_err(|e| format!("ensure finish join: {e}"))?;

    Ok(())
}

#[tauri::command]
pub async fn check_runtime(app: AppHandle) -> Result<(), String> {
    tauri::async_runtime::spawn_blocking(move || {
        let p = AppPaths::resolve();
        bootstrap::check_runtime(&app, &p)
    })
    .await
    .map_err(|e| format!("check_runtime join: {e}"))?
}

#[tauri::command]
pub async fn start_services(app: AppHandle) -> Result<(), String> {
    tauri::async_runtime::spawn_blocking(move || {
        let p = AppPaths::resolve();
        bootstrap::emit_phase(&app, &p, "starting", "Starting services");
        process::start(&p)?;
        if let Some(w) = app.get_webview_window("main") {
            let _ = w.set_title(&crate::desktop_conf::app_name());
        }
        navigate_ui(&app, &p)?;
        bootstrap::emit_phase(&app, &p, "ready", "Ready");
        Ok(())
    })
    .await
    .map_err(|e| format!("start_services join: {e}"))?
}

fn navigate_ui(app: &AppHandle, paths: &AppPaths) -> Result<(), String> {
    let Some(w) = app.get_webview_window("main") else {
        return Err("Main window missing".into());
    };

    let port = paths.app_port();
    let url_str = format!("http://127.0.0.1:{port}/#/login");
    let url = Url::parse(&url_str).map_err(|e| e.to_string())?;
    w.navigate(url)
        .map_err(|e| format!("navigate http failed: {e}"))?;
    let _ = w.set_title(&crate::desktop_conf::app_name());
    write_log(paths, &format!("navigate http ok: {url_str}"));
    Ok(())
}
