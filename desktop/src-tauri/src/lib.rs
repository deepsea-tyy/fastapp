pub mod bootstrap;
pub mod commands;
pub mod desktop_conf;
pub mod download;
pub mod exec;
pub mod install;
pub mod paths;
pub mod platform;
pub mod process;
pub mod uv_sync;

use tauri::{AppHandle, Manager};

use crate::paths::AppPaths;

#[cfg_attr(mobile, tauri::mobile_entry_point)]
pub fn run() {
    setup_ctrlc_handler();

    let mut builder = tauri::Builder::default()
        .plugin(tauri_plugin_shell::init())
        .invoke_handler(tauri::generate_handler![
            commands::get_app_paths,
            commands::ensure_runtime,
            commands::check_runtime,
            commands::start_services,
        ])
        .setup(|app| {
            desktop_conf::init();
            AppPaths::resolve().ensure_dirs();
            setup_tray(app.handle());
            Ok(())
        });

    #[cfg(desktop)]
    {
        builder = builder.plugin(tauri_plugin_single_instance::init(|app, _args, _cwd| {
            if let Some(w) = app.get_webview_window("main") {
                let _ = w.set_focus();
                let _ = w.show();
            }
        }));
    }

    builder
        .build(tauri::generate_context!())
        .expect("error while building tauri application")
        .run(|app_handle, event| {
            match event {
                tauri::RunEvent::Exit | tauri::RunEvent::ExitRequested { .. } => {
                    process_stop();
                }
                _ => {}
            }
            let _ = app_handle;
        });
}

fn process_stop() {
    uv_sync::stop();
    process::stop(&AppPaths::resolve());
}

#[cfg(unix)]
fn setup_ctrlc_handler() {
    let _ = ctrlc::set_handler(|| {
        process_stop();
        std::process::exit(0);
    });
}

#[cfg(not(unix))]
fn setup_ctrlc_handler() {}

fn setup_tray(app: &AppHandle) {
    use tauri::menu::{Menu, MenuItem};
    use tauri::tray::{MouseButton, MouseButtonState, TrayIconBuilder, TrayIconEvent};
    let show = MenuItem::with_id(app, "show", "Show", true, None::<&str>).unwrap();
    let retry_uv =
        MenuItem::with_id(app, "retry_uv_sync", "Retry uv sync", true, None::<&str>).unwrap();
    let quit = MenuItem::with_id(app, "quit", "Quit", true, None::<&str>).unwrap();
    let menu = Menu::with_items(app, &[&show, &retry_uv, &quit]).unwrap();
    let mut builder = TrayIconBuilder::new().menu(&menu);
    if let Some(icon) = app.default_window_icon() {
        builder = builder.icon(icon.clone());
    }
    let _tray = builder
        .on_menu_event(|app, event| match event.id.as_ref() {
            "show" => {
                if let Some(w) = app.get_webview_window("main") {
                    let _ = w.show();
                    let _ = w.set_focus();
                }
            }
            "retry_uv_sync" => {
                uv_sync::spawn_if_needed(app);
            }
            "quit" => {
                process_stop();
                app.exit(0);
            }
            _ => {}
        })
        .on_tray_icon_event(|tray, event| {
            if let TrayIconEvent::Click {
                button: MouseButton::Left,
                button_state: MouseButtonState::Up,
                ..
            } = event
            {
                let app = tray.app_handle();
                if let Some(w) = app.get_webview_window("main") {
                    let _ = w.show();
                    let _ = w.set_focus();
                }
            }
        })
        .build(app);
}
