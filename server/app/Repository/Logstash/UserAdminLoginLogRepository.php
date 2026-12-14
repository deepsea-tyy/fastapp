<?php

declare(strict_types=1);


namespace App\Repository\Logstash;

use App\Model\UserAccountLog;
use App\Repository\IRepository;
use Hyperf\Database\Model\Builder;

final class UserAdminLoginLogRepository extends IRepository
{
    public function __construct(
        protected readonly UserAccountLog $model
    ) {}

    public function getQuery(): Builder
    {
        return $this->model->newQuery()
            ->join('user', 'user.id', '=', 'user_account_log.user_id')
            ->select([
                'user_account_log.id',
                'user.username',
                'user_account_log.ip',
                'user_account_log.os',
                'user_account_log.device_id as browser',
                'user_account_log.type as status',
                'user_account_log.created_at as login_time',
            ])
            ->whereIn('user.user_type', [100, 300])
            ->where('user_account_log.type', 1);
    }

    public function handleSearch(Builder $query, array $params): Builder
    {
        $fields = [
            'username' => 'user.username',
            'ip' => 'user_account_log.ip',
            'os' => 'user_account_log.os',
            'browser' => 'user_account_log.device_id',
            'status' => 'user_account_log.type',
            'login_time' => 'user_account_log.created_at',
        ];
        foreach ($fields as $key => $field) {
            $value = $params[$key] ?? null;
            if (is_null($value) || $value == '') {
                continue;
            }
            if ($key == 'status' && is_numeric($value)) {
                $query->where($field, (int) $value);
                continue;
            }
            $query->where($field, 'like', "%{$value}%");
        }

        return $query;
    }

    public function handleOrderBy(Builder $query, array $params): Builder
    {
        return $query->orderBy('user_account_log.id', 'desc');
    }
}
