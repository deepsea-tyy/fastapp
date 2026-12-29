import fs from 'node:fs'
import path from 'node:path'
import { createRequire } from 'node:module'
import type { Theme } from 'unocss/preset-uno'
import { loadEnv } from 'vite'
import {
  defineConfig,
  presetAttributify,
  presetIcons,
  presetTypography,
  presetUno,
  transformerCompileClass,
  transformerDirectives,
  transformerVariantGroup,
} from 'unocss'

const require = createRequire(import.meta.url)
const jsonDir = path.dirname(require.resolve('@iconify/json/json/mdi.json'))
const localCollections = Object.fromEntries(
  fs.readdirSync(jsonDir).filter(f => f.endsWith('.json')).map((f) => {
    const prefix = f.slice(0, -5)
    return [prefix, () => require(path.join(jsonDir, f))]
  }),
)
const env = loadEnv(process.env.NODE_ENV == 'production' ? 'production' : 'development', process.cwd())
const useLocalIcon = env.VITE_APP_ICON_LOCAL == 'true'

export default defineConfig<Theme>({
  content: {
    pipeline: {
      include: [
        /\.(vue|svelte|[jt]sx|mdx?|scss|astro|elm|php|phtml|html)($|\?)/,
        'src/**/*.{scss,vue,js,ts,tsx}',
      ],
    },
  },
  shortcuts: [
    {
      'flex-center': 'flex justify-center items-center',
      'flex-col-center': 'flex flex-col justify-center items-center',
    },
  ],
  presets: [
    presetUno(),
    presetAttributify(),
    presetIcons({
      collections: useLocalIcon ? localCollections : undefined,
      extraProperties: {
        'display': 'inline-block',
        'vertical-align': 'middle',
      },
    }),
    presetTypography(),
  ],
  transformers: [
    transformerDirectives(),
    transformerVariantGroup(),
    transformerCompileClass(),
  ],
})
