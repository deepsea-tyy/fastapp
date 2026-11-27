import type { ResponseStruct } from '#/global'
import type { LoginResult } from '@/store/modules/useUserStore.ts'

export type AccountScene = 'register' | 'reset_password'

export interface AccountPayload {
  email: string
  vcode: string
  password: string
}

export function sendCode(email: string, scene: AccountScene): Promise<ResponseStruct<null>> {
  return useHttp().post('/admin/account/sendCode', { email, scene })
}

export function register(data: AccountPayload): Promise<ResponseStruct<LoginResult>> {
  return useHttp().post('/admin/account/register', data)
}

export function resetPassword(data: AccountPayload): Promise<ResponseStruct<null>> {
  return useHttp().post('/admin/account/resetPassword', data)
}
