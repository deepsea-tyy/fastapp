import useCache from '@/hooks/useCache.ts'
import type { ResponseStruct } from '#/global'
import useHttp from '@/hooks/auto-imports/useHttp.ts'
import request from '@/utils/http'
import { ResultCode } from '@/utils/ResultCode.ts'
import * as AccountApi from '~/base/api/account.ts'
import type { AccountPayload } from '~/base/api/account.ts'
import * as PermissionApi from '~/base/api/permission.ts'
import type { MenuVo, RoleVo } from '~/base/api/permission.ts'
import { recursionGetKey } from '@/utils/recursionGetKey.ts'
import useWebSocketStore from './useWebSocketStore'
import { hasSuperAdminRole } from '~/base/api/role.ts'

export interface LoginParams {
  username: string
  password: string
}

export interface LoginResult {
  access_token: string
  expire_at: number
  refresh_token: string
  verify_again?: string
}

export interface UserInfo {
  username: string
  nickname: string
  avatar: string
  phone: string
  email: string
  signed: string
  lang?: string
  dashboard: string
}

function getInfo(): Promise<ResponseStruct<UserInfo>> {
  return useHttp().get('/admin/passport/getInfo')
}

function loginApi(data: LoginParams): Promise<ResponseStruct<LoginResult>> {
  return useHttp().post('/admin/passport/login', data)
}

function listPayload<T>(raw: unknown): T[] {
  return Array.isArray(raw) ? raw : []
}

const useUserStore = defineStore(
  'useUserStore',
  () => {
    const cache = useCache()
    const router = useRouter()
    const token = ref<string | null>(cache.get('token', null))
    const locales = ref<any[]>([])
    const language = ref(cache.get('language', 'zh_CN'))
    const theme = ref(cache.get('theme', 'light'))
    const isLogin = computed(() => !!token.value)
    const userInfo = ref<any | null>(null)
    const menu = ref<MenuVo[]>([])
    const permissions = ref<string[]>([])
    const roles = ref<string[]>([])
    const dropdownMenuState = ref<{
      systemInfo: boolean
    }>({
      systemInfo: false,
    })

    function getDropdownMenu() {
      return dropdownMenuState.value
    }

    function setDropdownMenuState(key: string, state: boolean) {
      if (dropdownMenuState.value[key] !== undefined) {
        dropdownMenuState.value[key] = state
      }
    }

    function getMenu() {
      return menu.value
    }

    function setMenu(list: MenuVo[]) {
      menu.value = list
    }

    async function refreshRole() {
      const res = await PermissionApi.getRoles()
      setRoles(listPayload<RoleVo>(res.data))
    }

    async function refreshMenu() {
      const res = await PermissionApi.getMenus()
      setMenu(listPayload<MenuVo>(res.data))
    }

    function applyTokens(data: Pick<LoginResult, 'access_token' | 'expire_at' | 'refresh_token'>) {
      token.value = data.access_token
      cache.set('token', data.access_token)
      cache.set('expire', useDayjs().unix() + data.expire_at, { exp: data.expire_at })
      cache.set('refresh_token', data.refresh_token)
    }

    async function persistLoginTokens(data: LoginResult, username = '') {
      applyTokens(data)
      await usePluginStore().callHooks('login', { username, ...data })
    }

    async function bootstrapSession(force = false): Promise<boolean> {
      if (!force && getUserInfo())
        return true
      try {
        const routeStore = useRouteStore()
        const { data } = await getInfo()
        if (!data)
          throw new Error('getInfo empty')
        setUserInfo(data)
        if (data?.lang)
          setLanguage(data.lang)
        if (data?.theme)
          setTheme(data.theme)
        await refreshMenu()
        await refreshRole()
        await routeStore.initRoutes(router, getMenu())
        const codes: string[] = recursionGetKey(getMenu(), 'name')
        isSuperAdmin() && codes.unshift('*')
        setPermissions(codes)
        await usePluginStore().callHooks('getUserInfo', data)
        return true
      }
      catch {
        await logout()
        return false
      }
    }

    async function enterSession(data: LoginResult, username: string) {
      if (!data?.access_token)
        return
      await persistLoginTokens(data, username)
      if (!await bootstrapSession(true))
        return
      const redirect = router.currentRoute.value.query?.redirect
      const path = typeof redirect == 'string' && redirect ? redirect : '/'
      await router.replace({ path })
    }

    async function runAuthEntry(
      credentials: Record<string, unknown>,
      request: () => Promise<ResponseStruct<LoginResult>>,
    ): Promise<LoginResult> {
      await usePluginStore().callHooks('loginBefore', credentials)
      const res = await request()
      if (res.code != ResultCode.SUCCESS)
        throw res
      if (res.data?.verify_again)
        return res.data
      const username = String(credentials.username ?? credentials.email ?? '')
      await enterSession(res.data, username)
      return res.data
    }

    async function login(data: { username: string, password: string, code: string, [key: string]: any }) {
      return runAuthEntry(data, () => loginApi(data))
    }

    async function registerAndEnter(payload: AccountPayload) {
      return runAuthEntry(
        { username: payload.email.trim(), ...payload },
        () => AccountApi.register(payload),
      )
    }

    async function requestUserInfo(force = false) {
      await bootstrapSession(force)
    }

    let loggingOut = false

    /** 清本地会话并进登录页；服务端注销走裸 axios，不进 401 拦截器 */
    async function logout(redirect = router.currentRoute.value.fullPath) {
      if (loggingOut)
        return
      loggingOut = true
      try {
        await usePluginStore().callHooks('logout')
        const accessToken = token.value
        useTabStore().clearTab()
        useWebSocketStore().closeWebSocket()
        clearInfo()
        if (accessToken) {
          void request.createHttp().post('/admin/passport/logout', null, {
            headers: { Authorization: `Bearer ${accessToken}` },
          }).catch(() => {})
        }
        if (router.currentRoute.value.name != 'login') {
          await router.push({
            name: 'login',
            query: { redirect },
          })
        }
      }
      finally {
        loggingOut = false
      }
    }

    function setLanguage(langName: string) {
      if (!langName || typeof langName !== 'string' || !langName.trim()) return false
      language.value = langName.trim()
      cache.set('language', language.value)
      return true
    }

    function getLanguage() {
      return language.value
    }

    function setTheme(value: string) {
      if (!value || (value != 'light' && value != 'dark')) return false
      theme.value = value
      cache.set('theme', value)
      return true
    }

    function getTheme() {
      return theme.value
    }

    function getLocales(): any[] {
      return locales.value
    }

    function setLocales(localeArray: any[]): boolean {
      locales.value = localeArray
      return true
    }

    function getUserInfo(): any {
      return userInfo.value
    }

    function setUserInfo(data: any): boolean {
      userInfo.value = data
      return true
    }

    function getPermissions(): string[] {
      return permissions.value
    }

    function setPermissions(permissionArray: string[]): boolean {
      permissions.value = permissionArray
      return true
    }

    function getRoles(): string[] {
      return roles.value
    }

    function setRoles(roleArray: RoleVo[]): boolean {
      roles.value = roleArray.map(item => item.code) as string[]
      return true
    }

    /** 当前会话是否超管：只认角色标识 */
    function isSuperAdmin(): boolean {
      return hasSuperAdminRole(getRoles())
    }

    async function clearCache() {
      await useHttp().get('/admin/user/clearCache')
    }

    function clearInfo() {
      cache.remove('token')
      cache.remove('refresh_token')
      cache.remove('language')
      cache.remove('theme')
      cache.remove('expire')
      token.value = null
      language.value = ''
      theme.value = 'light'
      userInfo.value = null
      permissions.value = []
      roles.value = []
    }

    return {
      token,
      isLogin,
      login,
      registerAndEnter,
      requestUserInfo,
      logout,
      applyTokens,
      getDropdownMenu,
      setDropdownMenuState,
      clearCache,
      setLanguage,
      getLanguage,
      setTheme,
      getTheme,
      getUserInfo,
      setPermissions,
      getPermissions,
      getRoles,
      isSuperAdmin,
      getLocales,
      setLocales,
      getMenu,
    }
  },
)

export default useUserStore