
import type { PageList, ResponseStruct } from '#/global'

export interface RoleVo {
  id?: number
  name?: string
  code?: string
  data_scope?: number
  status?: number
  sort?: number
  remark?: string
}

/** 与后端 Role::CODE_SUPER_ADMIN 一致；只认标识，不认角色 id */
export const SUPER_ADMIN_ROLE_CODE = 'SuperAdmin'

/** 角色行是否超管角色 */
export function isSuperAdminRole(row?: Pick<RoleVo, 'code'> | null): boolean {
  return row?.code == SUPER_ADMIN_ROLE_CODE
}

/** 会话角色码列表是否含超管 */
export function hasSuperAdminRole(roleCodes: string[]): boolean {
  return roleCodes.includes(SUPER_ADMIN_ROLE_CODE)
}

export interface RoleSearchVo {
  name?: string
  code?: string
  status?: number
  [key: string]: any
}

export function page(data: RoleSearchVo): Promise<ResponseStruct<PageList<RoleVo>>> {
  return useHttp().get('/admin/role/list', { params: data })
}

export function create(data: RoleVo): Promise<ResponseStruct<null>> {
  return useHttp().post('/admin/role', data)
}

export function save(id: number, data: RoleVo): Promise<ResponseStruct<null>> {
  return useHttp().put(`/admin/role/${id}`, data)
}

export function deleteByIds(ids: number[]): Promise<ResponseStruct<null>> {
  return useHttp().delete('/admin/role', { data: ids })
}

export function getRolePermission(id: number): Promise<ResponseStruct<null>> {
  return useHttp().get(`/admin/role/${id}/permissions`)
}

export function setRolePermission(id: number, permissions: string[]): Promise<ResponseStruct<null>> {
  return useHttp().put(`/admin/role/${id}/permissions`, { permissions })
}

export function getRoleDepartments(id: number): Promise<ResponseStruct<Array<{ id: number; name: string }>>> {
  return useHttp().get(`/admin/role/${id}/departments`)
}

export function setRoleDepartments(id: number, departments: number[]): Promise<ResponseStruct<null>> {
  return useHttp().put(`/admin/role/${id}/departments`, { departments })
}
