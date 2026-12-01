import fs from 'fs';
import path from 'path';

const desktopRoot = process.env.DESKTOP_ROOT;
const bundleTargetsRaw = process.env.DESKTOP_TAURI_BUNDLES;
const iconPathsRaw = process.env.DESKTOP_ICON_PATHS;

if (!bundleTargetsRaw) {
  console.error('DESKTOP_TAURI_BUNDLES 无效');
  process.exit(1);
}

const bundleTargets = bundleTargetsRaw.split(',').map((s) => s.trim()).filter(Boolean);
if (bundleTargets.length === 0) {
  console.error('DESKTOP_TAURI_BUNDLES 无效');
  process.exit(1);
}

const iconPaths = iconPathsRaw ? iconPathsRaw.split(',') : [];
if (iconPaths.length === 0) {
  console.error('DESKTOP_ICON_PATHS 无效');
  process.exit(1);
}

const tauriConfPath = path.join(desktopRoot, 'src-tauri/tauri.conf.json');
const tauriConf = JSON.parse(fs.readFileSync(tauriConfPath, 'utf8'));

const desktop = tauriConf.plugins?.desktop || {};
for (const k of ['dataDir', 'logo']) {
  if (!desktop[k] || typeof desktop[k] !== 'string') {
    console.error('tauri.conf.json plugins.desktop 缺少字段: ' + k);
    process.exit(1);
  }
}
const logoAbs = path.join(desktopRoot, desktop.logo);
if (!fs.existsSync(logoAbs)) {
  console.error('logo 不存在: ' + logoAbs);
  process.exit(1);
}

const appPort = desktop.appPort;
const appWsPort = desktop.appWsPort;
if (!Number.isFinite(appPort) || !Number.isFinite(appWsPort)) {
  console.error('tauri.conf.json plugins.desktop.appPort / appWsPort 无效');
  process.exit(1);
}

if (!tauriConf.productName || !tauriConf.identifier) {
  console.error('tauri.conf.json 缺少 productName 或 identifier');
  process.exit(1);
}

const name = tauriConf.productName;
const mainBinaryName = name.replace(/\s+/g, '');
if (!mainBinaryName || /[/\\:*?"<>|]/.test(mainBinaryName)) {
  console.error('productName 无法派生合法 mainBinaryName: ' + name);
  process.exit(1);
}
tauriConf.mainBinaryName = mainBinaryName;

// 窗口标题默认空；运行时仅 uv_sync 写进度/失败（不显示产品名）
if (tauriConf.app?.windows?.[0]) {
  tauriConf.app.windows[0].title = '';
}

// 安装包不打运行时组件（cmd/fastapp/ui/storage/tools 均按 manifest 下载）
delete tauriConf.bundle.resources;
tauriConf.bundle.targets = bundleTargets;
tauriConf.bundle.icon = iconPaths;
fs.writeFileSync(tauriConfPath, JSON.stringify(tauriConf, null, 2) + '\n');

const capsPath = path.join(desktopRoot, 'src-tauri/capabilities/default.json');
const caps = JSON.parse(fs.readFileSync(capsPath, 'utf8'));
caps.description = `${name} desktop capabilities`;
fs.writeFileSync(capsPath, JSON.stringify(caps, null, 2) + '\n');

const splashPath = path.join(desktopRoot, 'splash/index.html');
let splash = fs.readFileSync(splashPath, 'utf8');
splash = splash.replace(/<title>[^<]*<\/title>/, `<title>${name}</title>`);
splash = splash.replace(/<h1>[^<]*<\/h1>/, `<h1>${name}</h1>`);
fs.writeFileSync(splashPath, splash);

console.error(
  `tauri.conf synced: productName=${name} mainBinaryName=${mainBinaryName} dataDir=${desktop.dataDir}`,
);
console.log(desktop.logo);
