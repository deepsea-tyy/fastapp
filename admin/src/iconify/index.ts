import { addCollection } from '@iconify/vue/offline'

const loaded = new Set<string>()
const pending = new Map<string, Promise<void>>()

async function downloadAndInstall(name: string) {
  const collection = Object.freeze(await fetch(`${import.meta.env.BASE_URL}icons/${name}-raw.json`).then(r => r.json()))
  addCollection(collection)
  loaded.add(name)
}

/** 按需安装本地集合，同一集合只加载一次 */
export function ensureCollection(prefix: string): Promise<void> {
  if (loaded.has(prefix))
    return Promise.resolve()
  let task = pending.get(prefix)
  if (!task) {
    task = downloadAndInstall(prefix).finally(() => pending.delete(prefix))
    pending.set(prefix, task)
  }
  return task
}
