import fs from 'node:fs'
import path from 'node:path'
import process from 'node:process'
import dayjs from 'dayjs'
import { lookupCollection } from '@iconify/json'
import { defineConfig, loadEnv, type PluginOption } from 'vite'
import pkg from './package.json'
import createVitePlugins from './vite'
import { exclude, include } from './vite/optimize'
import { generateOfflineIcons } from './scripts/gen.icons.mts'
import iconifyConfig from './src/iconify/index.json'

/** dev 时按需从 @iconify/json 落盘单个集合，避免全量铺开 */
function createLocalIconPlugin(): PluginOption {
  return {
    name: 'iconify-local-on-demand',
    configureServer(server) {
      server.middlewares.use(async (req, _res, next) => {
        const url = req.url ?? ''
        const base = server.config.base
        const rel = url.startsWith(base) ? url.slice(base.length) : url
        const match = rel.match(/^icons\/([a-z0-9-]+)-raw\.json$/)
        if (!match)
          return next()
        const prefix = match[1]
        if (!iconifyConfig.collections.includes(prefix))
          return next()
        const file = path.resolve(process.cwd(), 'public/icons', `${prefix}-raw.json`)
        if (fs.existsSync(file))
          return next()
        await fs.promises.writeFile(file, JSON.stringify(await lookupCollection(prefix)))
        next()
      })
    },
  }
}

// https://cn.vite.dev/config/
export default async ({ mode, command }) => {
  const env = loadEnv(mode, process.cwd())
  if (env.VITE_APP_ICON_LOCAL == 'true')
    await generateOfflineIcons(command == 'build')
  function isProduction(): boolean {
    return mode === 'production'
  }

  // 全局 scss 资源
  // const scssFiles: string[] = []
  // fs.readdirSync('src/assets/styles/resources').forEach((dirname) => {
  //   if (fs.statSync(`src/assets/styles/resources/${dirname}`).isFile()) {
  //     scssFiles.push(`@use "src/assets/styles/resources/${dirname}" as *;`)
  //   }
  // })

  return defineConfig({
    base: env.VITE_APP_ROOT_BASE,
    // 开发服务器选项 https://cn.vite.dev/config/#server-options
    server: {
      open: true,
      port: Number(env.VITE_APP_PORT ?? process.env.port),
    },
    esbuild: {
      drop: isProduction() ? ['console', 'debugger'] : [],
    },
    // 构建选项 https://cn.vite.dev/config/#server-fsserve-root
    build: {
      outDir: isProduction() ? 'dist' : `dist-${mode}`,
      sourcemap: env.VITE_BUILD_SOURCEMAP === 'true',
      minify: 'esbuild',
      rollupOptions: {
        output: {
          chunkFileNames: 'static/js/[name]-[hash].js',
          entryFileNames: 'static/js/[name]-[hash].js',
          assetFileNames: 'static/[ext]/[name]-[hash].[ext]',
          manualChunks: {
            echarts: ['echarts'], // 将 echarts 单独打包
          },
        },
      },
    },
    define: {
      __MINE_SYSTEM_INFO__: JSON.stringify({
        pkg: {
          version: pkg.version,
          dependencies: pkg.dependencies,
          devDependencies: pkg.devDependencies,
        },
        lastBuildTime: dayjs().format('YYYY-MM-DD HH:mm:ss'),
      }),
    },
    plugins: [
      ...createVitePlugins(env, command === 'build'),
      ...(env.VITE_APP_ICON_LOCAL == 'true' ? [createLocalIconPlugin()] : []),
    ],
    resolve: {
      alias: {
        '@': path.resolve(__dirname, 'src'),
        '#': path.resolve(__dirname, 'types'),
        '$': path.resolve(__dirname, 'src/plugins'),
        '~': path.resolve(__dirname, 'src/modules'),
      },
    },
    css: {
      preprocessorOptions: {
        scss: {
          api: 'modern-compiler',
          // additionalData: scssFiles.join(''),
          javascriptEnabled: true,
        },
      },
    },
    optimizeDeps: { include, exclude },
  })
}
