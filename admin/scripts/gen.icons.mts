import path from 'node:path'
import process from 'node:process'
import { exec } from 'node:child_process'
import fs from 'fs-extra'
import inquirer from 'inquirer'
import { lookupCollection, lookupCollections } from '@iconify/json'

type IconifyConfig = {
  /** 支持的所有图标集；本地数据只按需生成实际引用的集合 */
  collections: string[]
  /** 额外保留的本地集合，用于扫描不到的动态图标 */
  extraCollections?: string[]
}

const configPath = path.resolve(process.cwd(), 'src/iconify/index.json')
const outputDir = path.resolve(process.cwd(), 'public/icons')
const dataPath = path.resolve(process.cwd(), 'src/iconify/data.json')

/** 扫描代码与配置中实际引用的图标前缀，避免打包全量图标数据 */
function usedPrefixes(valid: Set<string>): string[] {
  const roots = [path.resolve(process.cwd(), 'src'), path.resolve(process.cwd(), '../server/plugin')]
  const exts = new Set(['.vue', '.ts', '.js', '.mts', '.json', '.php', '.sql', '.yaml', '.yml'])
  const re = /\b(?:i-)?([a-z][a-z0-9-]*):[a-z0-9_-]+/g
  const found = new Set<string>()

  function walk(dir: string) {
    if (!fs.existsSync(dir))
      return
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
      if (entry.name == 'node_modules' || entry.name == 'docs' || entry.name == 'dist' || entry.name.startsWith('dist-'))
        continue
      const full = path.join(dir, entry.name)
      if (entry.isDirectory()) {
        walk(full)
      }
      else if (exts.has(path.extname(entry.name)) && full != dataPath) {
        const text = fs.readFileSync(full, 'utf-8')
        for (const match of text.matchAll(re)) {
          if (valid.has(match[1]))
            found.add(match[1])
        }
      }
    }
  }

  for (const root of roots)
    walk(root)
  return [...found].sort()
}

/** 只生成实际引用的集合（外加 extraCollections），不铺全量数据 */
export async function generateOfflineIcons(build: boolean) {
  const config = fs.readJSONSync(configPath) as IconifyConfig
  const supported = new Set(config.collections)
  const prefixes = [...usedPrefixes(supported), ...(config.extraCollections ?? [])]
  await fs.ensureDir(outputDir)
  if (build)
    await fs.emptyDir(outputDir)

  for (const prefix of new Set(prefixes)) {
    if (!supported.has(prefix))
      continue
    const file = path.join(outputDir, `${prefix}-raw.json`)
    if (!build && fs.existsSync(file))
      continue
    await fs.writeJSON(file, await lookupCollection(prefix))
  }
}

/** 重建图标选择器数据（src/iconify/data.json）与所选集合的本地原始数据 */
async function writeIcons(collections: string[]) {
  await fs.emptyDir(outputDir)
  const collectionsMeta: object[] = []
  for (const prefix of collections) {
    const setData = await lookupCollection(prefix)
    collectionsMeta.push({
      prefix: setData.prefix,
      info: setData.info,
      icons: Object.keys(setData.icons),
    })
    await fs.writeJSON(path.join(outputDir, `${prefix}-raw.json`), setData)
  }
  await fs.writeJSON(dataPath, collectionsMeta)
}

async function generateIcons() {
  const lastChoose = fs.readJSONSync(configPath) as IconifyConfig
  const raw = await lookupCollections()
  const collections = Object.entries(raw).map(([id, item]) => ({
    ...item,
    id,
  })).sort((a, b) => a.name.localeCompare(b.name))

  inquirer.prompt([
    {
      type: 'checkbox',
      message: '请选择需要生成的图标集',
      name: 'collections',
      choices: collections.map(item => ({
        name: `${item.name} (${item.total} icons)`,
        value: item.id,
      })),
      default: lastChoose.extraCollections ?? [],
    },
  ]).then(async (answers) => {
    await writeIcons(answers.collections)
    exec('eslint src/iconify/data.json --cache --fix')
  })
}

if (process.argv[1]?.endsWith('gen.icons.mts'))
  generateIcons().then()
