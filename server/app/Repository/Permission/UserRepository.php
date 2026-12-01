<?php

declare(strict_types=1);

namespace App\Repository\Permission;

use App\Http\CurrentUser;
use App\Model\User;
use App\Repository\IRepository;
use Hyperf\Collection\Arr;
use Hyperf\Collection\Collection;
use Hyperf\Context\ApplicationContext;
use Hyperf\Database\Model\Builder;
use Hyperf\Database\Model\Relations\BelongsToMany;

/**
 * Class UserRepository.
 * @extends IRepository<User>
 */
final class UserRepository extends IRepository
{
    public function __construct(protected readonly User $model)
    {
    }

    public function handleSearch(Builder $query, array $params): Builder
    {
        if (Arr::has($params, 'created_by')) {
            $this->currentUser()->applyUserDataScope($query, $params['created_by']);
            unset($params['created_by']);
        }

        if (Arr::has($params, 'phone')) {
            $query->whereHas('adminSetting', static function (Builder $q) use ($params) {
                $q->where('phone', 'like', Arr::get($params, 'phone') . '%');
            });
            unset($params['phone']);
        }

        if (Arr::has($params, 'nickname')) {
            $query->whereHas('profile', static function (Builder $q) use ($params) {
                $q->where('nickname', 'like', '%' . Arr::get($params, 'nickname') . '%');
            });
            unset($params['nickname']);
        }

        $query->with([
            'profile',
            'adminSetting',
            'roles' => static function (BelongsToMany $q) {
                $q->select('role.id', 'role.code');
            },
        ]);
        return parent::handleSearch($query, $params);
    }

    public function handleItems(Collection $items): Collection
    {
        foreach ($items as $item) {
            $item->appendRoleCodesForAdminList();
            $item->setHidden(['profile', 'adminSetting', 'password']);
            foreach ($item->adminSetting?->toArray() ?? [] as $k => $v) {
                if ($k == 'id') continue;
                $item[$k] = $v;
            }
            foreach ($item->profile?->toArray() ?? [] as $k => $v) {
                if ($k == 'id') continue;
                $item[$k] = $v;
            }
        }
        return $items;
    }

    private function currentUser(): CurrentUser
    {
        return ApplicationContext::getContainer()->get(CurrentUser::class);
    }
}
