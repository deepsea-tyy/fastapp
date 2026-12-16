//! Manifest / 7z 下载与 runtime.json。不含 UI 进度、不含解压、不含进程。

use std::collections::BTreeMap;
use std::fs;
use std::io::{Read, Write};
use std::path::{Path, PathBuf};
use std::time::{Duration, Instant};

use serde::{Deserialize, Serialize};
use sha2::{Digest, Sha256};

use crate::desktop_conf;
use crate::paths::{dev_pkg_dir, AppPaths};
use crate::platform;

/// 安装顺序（串行）：cmd → fastapp → ui → tools → storage。
pub const COMPONENTS: &[&str] = &["cmd", "fastapp", "ui", "tools", "storage"];

pub const PKG_SCHEMA: u32 = 1;

fn is_platform_component(name: &str) -> bool {
    name == "cmd" || name == "fastapp"
}

#[derive(Debug, Clone, Deserialize, Serialize)]
pub struct ComponentSpec {
    pub version: String,
    pub sha256: String,
    #[serde(default)]
    pub size: Option<u64>,
}

#[derive(Debug, Clone, Deserialize, Serialize)]
pub struct RuntimeManifest {
    #[serde(default = "default_schema")]
    pub schema: u32,
    pub version: String,
    pub platform: String,
    pub components: BTreeMap<String, ComponentSpec>,
}

fn default_schema() -> u32 {
    PKG_SCHEMA
}

#[derive(Debug, Clone, Deserialize, Serialize)]
pub struct InstalledComponent {
    pub version: String,
    pub sha256: String,
}

#[derive(Debug, Clone, Deserialize, Serialize, Default)]
pub struct RuntimeState {
    pub version: String,
    pub components: BTreeMap<String, InstalledComponent>,
}

/// 远程或本地缓存的 manifest。`cached` 表示远程失败后读 `.download/manifest.json`。
pub struct FetchedManifest {
    pub label: String,
    pub manifest: RuntimeManifest,
    pub cached: bool,
}

/// 拉 manifest：远程优先；失败则读缓存。无远程且无缓存 → Err（首次）。
pub fn fetch_manifest(paths: &AppPaths) -> Result<FetchedManifest, String> {
    let url = resolve_manifest_url()?;
    match fetch_bytes(&url) {
        Ok(raw) => {
            let manifest = parse_manifest(&raw)?;
            fs::create_dir_all(paths.download_dir()).map_err(|e| e.to_string())?;
            fs::write(paths.download_dir().join("manifest.json"), &raw)
                .map_err(|e| e.to_string())?;
            Ok(FetchedManifest {
                label: url,
                manifest,
                cached: false,
            })
        }
        Err(err) => {
            let cache = paths.download_dir().join("manifest.json");
            match read_manifest_file(&cache) {
                Ok(manifest) => Ok(FetchedManifest {
                    label: format!("cache:{}", cache.display()),
                    manifest,
                    cached: true,
                }),
                Err(_) => Err(err),
            }
        }
    }
}

fn parse_manifest(raw: &[u8]) -> Result<RuntimeManifest, String> {
    let manifest: RuntimeManifest =
        serde_json::from_slice(raw).map_err(|e| format!("manifest parse failed: {e}"))?;
    if manifest.schema != PKG_SCHEMA {
        return Err(format!(
            "unsupported manifest schema={} (need {PKG_SCHEMA})",
            manifest.schema
        ));
    }
    for key in COMPONENTS {
        if !manifest.components.contains_key(*key) {
            return Err(format!("manifest missing components.{key}"));
        }
    }
    verify_component_signatures(&manifest)?;
    Ok(manifest)
}

/// 清单检查：组件签名（7z 的 sha256）须非空且两两不同，
/// 否则按签名判断“是否变化”会把多个组件误判成同一个。
fn verify_component_signatures(manifest: &RuntimeManifest) -> Result<(), String> {
    let mut seen: BTreeMap<&str, &str> = BTreeMap::new();
    for key in COMPONENTS {
        let spec = &manifest.components[*key];
        if spec.sha256.is_empty() {
            return Err(format!("components.{key}.sha256 is empty"));
        }
        if let Some(other) = seen.insert(spec.sha256.as_str(), *key) {
            return Err(format!(
                "duplicate component signature between {other} and {key}: {}",
                spec.sha256
            ));
        }
    }
    Ok(())
}

fn read_manifest_file(path: &Path) -> Result<RuntimeManifest, String> {
    if !path.is_file() {
        return Err("no cached manifest".into());
    }
    let raw = fs::read(path).map_err(|e| e.to_string())?;
    parse_manifest(&raw)
}

pub fn load_runtime_state(paths: &AppPaths) -> RuntimeState {
    let path = paths.runtime_state_path();
    if !path.is_file() {
        return RuntimeState::default();
    }
    fs::read_to_string(&path)
        .ok()
        .and_then(|s| serde_json::from_str(&s).ok())
        .unwrap_or_default()
}

pub fn save_runtime_state(paths: &AppPaths, state: &RuntimeState) -> Result<(), String> {
    if let Some(parent) = paths.runtime_state_path().parent() {
        fs::create_dir_all(parent).map_err(|e| e.to_string())?;
    }
    let raw = serde_json::to_vec_pretty(state).map_err(|e| e.to_string())?;
    fs::write(paths.runtime_state_path(), raw).map_err(|e| e.to_string())
}

pub fn needs_update(spec: &ComponentSpec, installed: &RuntimeState, name: &str, force: bool) -> bool {
    if force {
        return true;
    }
    // 只看组件签名（7z 的 sha256）：签名未变即跳过。版本 bump 只动了部分组件时，
    // 其余组件签名不变，不跟着重下；非 semver。
    match installed.components.get(name) {
        Some(local) if local.sha256 == spec.sha256 => false,
        _ => true,
    }
}

/// 串行下载单个组件。`on_progress(downloaded, total)` 仅字节进度。
pub fn download_component(
    paths: &AppPaths,
    name: &str,
    spec: &ComponentSpec,
    mut on_progress: impl FnMut(u64, Option<u64>),
) -> Result<PathBuf, String> {
    let dest = paths.download_dir().join(format!("{name}.7z"));
    if dest.is_file() && archive_matches_spec(&dest, spec) {
        if let Some(total) = spec.size {
            on_progress(total, Some(total));
        }
        return Ok(dest);
    }
    if dest.is_file() {
        let _ = fs::remove_file(&dest);
    }

    fs::create_dir_all(paths.download_dir()).map_err(|e| e.to_string())?;
    let tmp = dest.with_extension("7z.part");
    if tmp.is_file() {
        let _ = fs::remove_file(&tmp);
    }

    let url = resolve_pkg_url(name)?;
    let digest = download_to_file(&url, &tmp, spec.size, &mut on_progress)?;
    let got_size = fs::metadata(&tmp).map(|m| m.len()).unwrap_or(0);
    if let Some(expected) = spec.size {
        if expected > 0 && got_size != expected {
            let _ = fs::remove_file(&tmp);
            return Err(format!(
                "{name} size mismatch: expect={expected} got={got_size}"
            ));
        }
    }
    if digest != spec.sha256 {
        let _ = fs::remove_file(&tmp);
        return Err(format!(
            "{name} sha256 mismatch: expect={} got={}",
            spec.sha256, digest
        ));
    }
    #[cfg(windows)]
    {
        if dest.exists() {
            fs::remove_file(&dest).map_err(|e| e.to_string())?;
        }
    }
    fs::rename(&tmp, &dest).map_err(|e| e.to_string())?;
    Ok(dest)
}

fn archive_matches_spec(path: &Path, spec: &ComponentSpec) -> bool {
    let Ok(existing) = sha256_file(path) else {
        return false;
    };
    if existing != spec.sha256 {
        return false;
    }
    if let Some(expected) = spec.size {
        if expected > 0 {
            let len = fs::metadata(path).map(|m| m.len()).unwrap_or(0);
            return len == expected;
        }
    }
    true
}

fn resolve_manifest_url() -> Result<String, String> {
    let configured = desktop_conf::manifest_url();
    if !configured.is_empty() {
        return Ok(append_query(
            &configured,
            &[
                ("platform", platform::dev_pkg_platform()),
                ("v", &PKG_SCHEMA.to_string()),
            ],
        ));
    }
    let local = dev_pkg_dir()
        .join(platform::dev_pkg_platform())
        .join("manifest.json");
    if local.is_file() {
        return Ok(path_to_file_url(&local));
    }
    Err(
        "plugins.desktop.manifestUrl is empty and local server/storage/pkg/v1/<platform>/manifest.json is missing"
            .into(),
    )
}

fn resolve_pkg_url(component: &str) -> Result<String, String> {
    let platform = platform::dev_pkg_platform();
    let configured = desktop_conf::manifest_url();
    if !configured.is_empty() {
        let pkg_endpoint = replace_manifest_with_pkg(&configured)?;
        return Ok(append_query(
            &pkg_endpoint,
            &[
                ("platform", platform),
                ("component", component),
                ("v", &PKG_SCHEMA.to_string()),
            ],
        ));
    }
    let path = if is_platform_component(component) {
        dev_pkg_dir()
            .join(platform)
            .join(format!("{component}.7z"))
    } else {
        dev_pkg_dir()
            .join("common")
            .join(format!("{component}.7z"))
    };
    if !path.is_file() {
        return Err(format!("local pkg missing: {}", path.display()));
    }
    Ok(path_to_file_url(&path))
}

fn replace_manifest_with_pkg(manifest_url: &str) -> Result<String, String> {
    let base = match manifest_url.find('?') {
        Some(idx) => &manifest_url[..idx],
        None => manifest_url,
    };
    if let Some((prefix, _)) = base.rsplit_once("/manifest") {
        return Ok(format!("{prefix}/pkg"));
    }
    Err(format!(
        "cannot derive pkg API from manifestUrl: {manifest_url}"
    ))
}

fn append_query(url: &str, pairs: &[(&str, &str)]) -> String {
    let mut out = url.to_string();
    for (i, (k, v)) in pairs.iter().enumerate() {
        if i == 0 && !out.contains('?') {
            out.push('?');
        } else {
            out.push('&');
        }
        out.push_str(k);
        out.push('=');
        out.push_str(v);
    }
    out
}

fn fetch_bytes(url: &str) -> Result<Vec<u8>, String> {
    if let Some(path) = file_url_to_path(url) {
        return fs::read(&path).map_err(|e| format!("failed to read local file {}: {e}", path.display()));
    }
    let resp = ureq::get(url)
        .call()
        .map_err(|e| format!("download failed {url}: {e}"))?;
    let mut buf = Vec::new();
    resp.into_reader()
        .read_to_end(&mut buf)
        .map_err(|e| format!("failed to read response {url}: {e}"))?;
    Ok(buf)
}

fn download_to_file(
    url: &str,
    dest: &Path,
    fallback_total: Option<u64>,
    on_progress: &mut dyn FnMut(u64, Option<u64>),
) -> Result<String, String> {
    let (mut reader, total): (Box<dyn Read>, Option<u64>) = if let Some(path) = file_url_to_path(url)
    {
        let meta = fs::metadata(&path)
            .map_err(|e| format!("failed to read local file {}: {e}", path.display()))?;
        let total = Some(meta.len()).or(fallback_total.filter(|n| *n > 0));
        let file = fs::File::open(&path)
            .map_err(|e| format!("failed to read local file {}: {e}", path.display()))?;
        (Box::new(file), total)
    } else {
        let resp = ureq::get(url)
            .call()
            .map_err(|e| format!("download failed {url}: {e}"))?;
        let header_total = resp
            .header("Content-Length")
            .and_then(|s| s.parse::<u64>().ok())
            .filter(|n| *n > 0);
        let total = header_total.or(fallback_total.filter(|n| *n > 0));
        (Box::new(resp.into_reader()), total)
    };

    let mut file = fs::File::create(dest).map_err(|e| e.to_string())?;
    let mut hasher = Sha256::new();
    let mut downloaded: u64 = 0;
    let mut last_emit = Instant::now() - Duration::from_secs(1);
    let mut emit = |downloaded: u64, force: bool| {
        if force || last_emit.elapsed() >= Duration::from_millis(120) {
            on_progress(downloaded, total);
            last_emit = Instant::now();
        }
    };

    let mut buf = [0u8; 64 * 1024];
    emit(0, true);
    loop {
        let n = reader
            .read(&mut buf)
            .map_err(|e| format!("read failed {url}: {e}"))?;
        if n == 0 {
            break;
        }
        file.write_all(&buf[..n]).map_err(|e| e.to_string())?;
        hasher.update(&buf[..n]);
        downloaded += n as u64;
        emit(downloaded, false);
    }
    emit(downloaded, true);
    Ok(hex::encode(hasher.finalize()))
}

fn sha256_file(path: &Path) -> Result<String, String> {
    let mut file = fs::File::open(path).map_err(|e| e.to_string())?;
    let mut hasher = Sha256::new();
    let mut buf = [0u8; 64 * 1024];
    loop {
        let n = file.read(&mut buf).map_err(|e| e.to_string())?;
        if n == 0 {
            break;
        }
        hasher.update(&buf[..n]);
    }
    Ok(hex::encode(hasher.finalize()))
}

fn path_to_file_url(path: &Path) -> String {
    let abs = path
        .canonicalize()
        .unwrap_or_else(|_| path.to_path_buf());
    let s = abs.to_string_lossy().replace('\\', "/");
    if s.starts_with('/') {
        format!("file://{s}")
    } else {
        format!("file:///{s}")
    }
}

fn file_url_to_path(url: &str) -> Option<PathBuf> {
    let rest = url.strip_prefix("file://")?;
    #[cfg(windows)]
    {
        let p = rest.trim_start_matches('/');
        if p.len() >= 2 && p.as_bytes().get(1) == Some(&b':') {
            return Some(PathBuf::from(p));
        }
        return Some(PathBuf::from(rest));
    }
    #[cfg(not(windows))]
    {
        Some(PathBuf::from(rest))
    }
}
