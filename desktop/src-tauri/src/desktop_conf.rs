use std::fs;
use std::path::PathBuf;
use std::sync::OnceLock;

static DESKTOP: OnceLock<DesktopConf> = OnceLock::new();

#[derive(Debug, Clone)]
pub struct DesktopConf {
    pub data_dir: String,
    pub app_port: u16,
    pub app_ws_port: u16,
    pub manifest_url: String,
    pub model_pkg_base: String,
}

impl DesktopConf {
    fn load(path: &std::path::Path) -> Option<Self> {
        let raw = fs::read_to_string(path).ok()?;
        let v: serde_json::Value = serde_json::from_str(&raw).ok()?;
        let desktop = v.get("plugins")?.get("desktop")?;
        // productName 只给壳/包脚本与打包元数据用，运行时标题由 uv_sync 独占（默认空）
        Some(Self {
            data_dir: desktop["dataDir"].as_str()?.to_string(),
            app_port: desktop["appPort"].as_u64()? as u16,
            app_ws_port: desktop["appWsPort"].as_u64()? as u16,
            manifest_url: desktop
                .get("manifestUrl")
                .and_then(|x| x.as_str())
                .unwrap_or("")
                .to_string(),
            model_pkg_base: desktop
                .get("modelPkgBase")
                .and_then(|x| x.as_str())
                .unwrap_or("")
                .to_string(),
        })
    }
}

pub fn init() {
    let path = conf_path();
    let cfg = DesktopConf::load(&path).unwrap_or_else(|| {
        panic!(
            "tauri.conf.json missing or invalid: {} (run shell-prep via pnpm dev|build first)",
            path.display()
        )
    });
    let _ = DESKTOP.set(cfg);
}

fn conf_path() -> PathBuf {
    PathBuf::from(env!("CARGO_MANIFEST_DIR")).join("tauri.conf.json")
}

pub fn config() -> &'static DesktopConf {
    DESKTOP.get().expect("desktop conf not initialized")
}

pub fn data_dir_name() -> String {
    config().data_dir.clone()
}

pub fn app_port() -> u16 {
    config().app_port
}

pub fn app_ws_port() -> u16 {
    config().app_ws_port
}

pub fn manifest_url() -> String {
    config().manifest_url.clone()
}

pub fn model_pkg_base() -> String {
    config().model_pkg_base.clone()
}
