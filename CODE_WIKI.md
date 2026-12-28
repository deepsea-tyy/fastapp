# FastApp Code Wiki

> 全局代码知识库导航。`code/` 按「架构 → 子系统 → 工具」三组划分，编号 01–12 全局唯一；每个主题只在一处写细节，其余文档只链接。

## 架构 `code/architecture/`

| 文档 | 内容 |
|---|---|
| [01-项目概述与整体架构](code/architecture/01-项目概述与整体架构.md) | 目录总览、分层图、技术栈速查 |
| [02-后端架构](code/architecture/02-后端架构.md) | `server/` 启动、分层链路、命名规范、JWT/中间件、**签钥与桌面转发（§九）**、关键文件索引 |
| [03-前端架构](code/architecture/03-前端架构.md) | `admin/` 启动、路由/渲染链路、Pinia、组件库、表单/表格/图标、上传、HTTP 响应约定 |
| [04-企业官网](code/architecture/04-企业官网.md) | `website/` Nuxt 4.2 SSR/SSG、页面与部署 |

## 子系统 `code/systems/`

| 文档 | 内容 |
|---|---|
| [05-WebSocket系统](code/systems/05-WebSocket系统.md) | 分层与事件驱动、插件处理器、连接生命周期、Redis、水平扩展、安全 |
| [06-权限系统](code/systems/06-权限系统.md) | RBAC 功能权限、Permission 注解、5 种 `data_scope`、DataScopeTool、SuperAdmin |
| [07-翻译链路](code/systems/07-翻译链路.md) | 字典 / locale / 展示 helper、`useScope`、一键复用、坑位 |
| [08-IP位置查询](code/systems/08-IP位置查询.md) | `IpLocationService`：多 API 降级、24h 缓存、多语言、内网识别 |
| [09-监听与异步操作](code/systems/09-监听与异步操作.md) | 事件/监听器、`Tools::eventDispatcher`、协程与异步速查 |

## 工具 `code/tools/`

| 文档 | 内容 |
|---|---|
| [10-代码生成器](code/tools/10-代码生成器.md) | `gen:code` 参数、模式差异、字段映射、验证规则、模板 |
| [11-插件系统](code/tools/11-插件系统.md) | 目录与 config.json、插件类型、安装/同步命令、后端语言包 |
| [12-数据库备份工具](code/tools/12-数据库备份工具.md) | `ds:backup-{migrations,seeders,import}` 参数与恢复流程 |

## 快速定位

| 关键词 | 文档 |
|---|---|
| 签钥 / 桌面转发 / 后端分层 | 02 §四、§九 |
| 权限注解 / 数据范围 / 超管 | 06 |
| 字典 / i18n / 文案键 | 07 |
| WS 推送 / 事件监听 / 异步 | 05 · 09 |
| CRUD / 插件 / 数据库备份 | 10 · 11 · 12 |

## 其它文档域

- Story Studio 插件业务文档：[docs/README.md](server/plugin/ds/storyStudio/docs/README.md)（六个菜单入口 + 全局契约）
- 桌面打包与运行时：[desktop/README.md](desktop/README.md)
- 本地 AI 推理 / 协议：`tools/docs/`
