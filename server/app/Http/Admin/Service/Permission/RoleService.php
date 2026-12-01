<?php

declare(strict_types=1);

namespace App\Http\Admin\Service\Permission;

use App\Common\IService;
use App\Common\ResultCode;
use App\Exception\BusinessException;
use App\Model\Enums\User\Status;
use App\Model\Permission\Role;
use App\Repository\Permission\MenuRepository;
use App\Repository\Permission\RoleRepository;
use Hyperf\Collection\Collection;

/**
 * 角色 CRUD / 菜单与部门授权。超管只认 Role::CODE_SUPER_ADMIN，禁止变更与占用该标识。
 *
 * @extends IService<Role>
 */
final class RoleService extends IService
{
    public function __construct(
        protected readonly RoleRepository $repository,
        protected readonly MenuRepository $menuRepository,
    ) {}

    public function create(array $data): mixed
    {
        $this->assertCodeAssignable((string) ($data['code'] ?? ''));
        return parent::create($data);
    }

    public function updateById(mixed $id, array $data): mixed
    {
        $role = $this->requireRole((int) $id);
        $this->assertMutable($role);
        if (array_key_exists('code', $data)) {
            $this->assertCodeAssignable((string) $data['code']);
        }
        return parent::updateById($id, $data);
    }

    public function deleteById(mixed $id, array $where = []): int
    {
        foreach (\is_array($id) ? $id : [$id] as $roleId) {
            $this->assertMutable($this->requireRole((int) $roleId));
        }
        return parent::deleteById($id, $where);
    }

    /** 注册默认角色：按 code 幂等确保存在 */
    public function ensureRegisterDefault(): Role
    {
        return $this->ensureByCode(Role::CODE_REGISTER_DEFAULT, [
            'name' => '管理员',
            'status' => Status::Normal->value,
            'data_scope' => 5,
        ]);
    }

    /** 桌面本地注册：超管角色按 code 幂等确保存在 */
    public function ensureSuperAdmin(): Role
    {
        return $this->ensureByCode(Role::CODE_SUPER_ADMIN, [
            'name' => '超级管理员',
            'status' => Status::Normal->value,
            'data_scope' => 1,
        ]);
    }

    public function ensureByCode(string $code, array $defaults): Role
    {
        /** @var Role $role */
        $role = Role::query()->firstOrCreate(['code' => $code], $defaults);
        return $role;
    }

    public function getRolePermission(int $id): Collection
    {
        $role = $this->requireRole($id);
        if ($role->isSuperAdminRole()) {
            return $this->menuRepository->list();
        }
        return $role->menus()->get();
    }

    public function batchGrantPermissionsForRole(int $id, array $permissionsCode): void
    {
        $role = $this->requireRole($id);
        $this->assertMutable($role);
        if (!$permissionsCode) {
            $role->menus()->detach();
            return;
        }
        $role->menus()->sync(
            $this->menuRepository
                ->list(['name' => $permissionsCode])
                ->map(static fn ($item) => $item->id)
                ->toArray()
        );
    }

    public function getRoleDepartments(int $id): Collection
    {
        return $this->requireRole($id)->departments()->get();
    }

    public function batchGrantDepartmentsForRole(int $id, array $departmentIds): void
    {
        $role = $this->requireRole($id);
        $this->assertMutable($role);
        if (!$departmentIds) {
            $role->departments()->detach();
            return;
        }
        $role->departments()->sync($departmentIds);
    }

    private function requireRole(int $id): Role
    {
        $role = $this->repository->findById($id);
        if (!$role instanceof Role) {
            throw new BusinessException(code: ResultCode::NOT_FOUND);
        }
        return $role;
    }

    private function assertMutable(Role $role): void
    {
        if ($role->isSuperAdminRole()) {
            throw new BusinessException(code: ResultCode::FORBIDDEN, message: '超级管理员角色为内置最高权限，不允许变更');
        }
    }

    private function assertCodeAssignable(string $code): void
    {
        if ($code == Role::CODE_SUPER_ADMIN) {
            throw new BusinessException(code: ResultCode::FORBIDDEN, message: '超级管理员角色标识不可占用');
        }
    }
}
