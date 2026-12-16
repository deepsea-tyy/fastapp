
import type { AxiosInstance, AxiosRequestConfig, AxiosResponse } from 'axios'
import axios from 'axios'
import Message from 'vue-m-message'
import { useDebounceFn } from '@vueuse/core'
import useCache from '@/hooks/useCache.ts'
import { ResultCode } from './ResultCode.ts'

const cache = useCache()

const requestList = ref<Array<(ok: boolean) => void>>([])
const isRefreshToken = ref(false)
let kicking = false

function createHttp(baseUrl: string | null = null, config: AxiosRequestConfig = {}): AxiosInstance {
  const env = import.meta.env
  const instance = axios.create({
    baseURL: baseUrl ?? env.VITE_APP_API_BASEURL,
    timeout: 1000 * 15,
    responseType: 'json',
    ...config,
  })
  // 所有实例共用同一套请求头：语言始终取当前会话语言，显式传入的头优先
  instance.interceptors.request.use(
    async (requestConfig) => {
      const userStore = useUserStore()
      const headers: Record<string, string> = {
        'Accept-Language': userStore.getLanguage(),
      }
      const token = userStore.token
      if (token) {
        headers.Authorization = `Bearer ${token}`
      }
      requestConfig.headers = Object.assign(headers, requestConfig.headers)

      await usePluginStore().callHooks('networkRequest', requestConfig)
      return requestConfig
    },
  )
  return instance
}

const http: AxiosInstance = createHttp()

/** 提示并踢回登录；由 store.logout 清会话。防并发 401 反复踢 */
async function kickSession(message: string) {
  if (kicking)
    return
  kicking = true
  try {
    Message.error(message, { zIndex: 9999 })
    await useUserStore().logout()
  }
  finally {
    kicking = false
  }
}

function flushQueue(ok: boolean) {
  requestList.value.forEach(cb => cb(ok))
  requestList.value = []
}

http.interceptors.response.use(
  async (response: AxiosResponse): Promise<any> => {
    const userStore = useUserStore()
    await usePluginStore().callHooks('networkResponse', response)
    const config = response.config

    if (response.request.responseType === 'blob' || response.request.responseType === 'arraybuffer') {
      // 处理 JSON 格式的错误响应
      if (response.data instanceof Blob && response.data.type === 'application/json') {
        return new Promise((resolve, reject) => {
          const reader = new FileReader()
          reader.onload = () => {
            const result = JSON.parse(reader.result as string)
            if (result.code != ResultCode.SUCCESS) {
              Message.error(result.message || '下载失败', { zIndex: 9999 })
              reject(result)
            }
          }
          reader.readAsText(response.data)
        })
      }

      // 正常的文件下载响应
      const disposition = response.headers['content-disposition']
      let fileName = '未命名文件'
      if (disposition) {
        const match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/)
        if (match && match[1]) {
          fileName = decodeURIComponent(match[1].replace(/['"]/g, ''))
        }
      }

      return Promise.resolve({
        data: response.data,
        fileName,
        headers: response.headers,
      })
    }

    if (response?.data?.code == ResultCode.SUCCESS) {
      return Promise.resolve(response.data)
    }

    const errorData = response.data ? { ...response.data, _errorHandled: true } : { _errorHandled: true }

    switch (response?.data?.code) {
      case ResultCode.UNAUTHORIZED: {
        // 已在踢出 / 未登录：直接失败，禁止挂进刷新队列
        if (kicking || !userStore.isLogin)
          return Promise.reject(errorData)

        // 刷新进行中：排队等结果（成功重放 / 失败 reject）
        if (isRefreshToken.value) {
          return new Promise((resolve, reject) => {
            requestList.value.push((ok) => {
              if (!ok) {
                reject(errorData)
                return
              }
              config.headers!.Authorization = `Bearer ${cache.get('token')}`
              resolve(http(config))
            })
          })
        }

        isRefreshToken.value = true
        const refreshToken = cache.get('refresh_token')
        if (!refreshToken) {
          isRefreshToken.value = false
          await kickSession(response?.data?.message ?? '登录已过期')
          return Promise.reject(errorData)
        }

        try {
          const refreshTokenResponse = await createHttp().get('/admin/passport/refresh', {
            params: { refresh_token: refreshToken },
          })
          if (refreshTokenResponse.data.code != ResultCode.SUCCESS)
            throw new Error('refresh failed')

          const { data } = refreshTokenResponse.data
          userStore.applyTokens(data)
          config.headers!.Authorization = `Bearer ${userStore.token}`
          flushQueue(true)
          return http(config)
        }
        catch {
          flushQueue(false)
          await kickSession(response?.data?.message ?? '登录已过期')
          return Promise.reject(errorData)
        }
        finally {
          isRefreshToken.value = false
        }
      }
      case ResultCode.DISABLED: {
        await kickSession(response?.data?.message ?? '账号已被禁用')
        break
      }
      default:
        Message.error(response?.data?.message ?? '服务器错误', { zIndex: 9999 })
        break
    }

    return Promise.reject(errorData)
  },
  async (error: any) => {
    const serverError = useDebounceFn(async () => {
      if (error?.response?.status == 500) {
        Message.error(error.message ?? '服务器错误', { zIndex: 9999 })
      }
    }, 3000, { maxWait: 5000 })
    await serverError()
    return Promise.reject(error)
  },
)

export default {
  http,
  createHttp,
}
