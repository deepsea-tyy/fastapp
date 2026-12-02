/// <reference types="vite/client" />

interface ImportMetaEnv {
  readonly VITE_APP_LOGO?: string
  readonly VITE_APP_DESKTOP?: string
  readonly VITE_LOGIN_ADMIN_CAPTCHA?: string
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}
