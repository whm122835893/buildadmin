<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 回收站（软删除统一恢复/彻底删除，对齐 houtai trash 机制）
 */
class Trash extends Model
{
    protected $name = 'nft_trash';

    protected $autoWriteTimestamp = false;

    /**
     * 类型中文名映射（trash_type → 中文名）
     */
    public const TYPE_NAMES = [
        'user'         => '用户',
        'order'        => '订单',
        'collection'   => '藏品',
        'category'     => '分类',
        'announcement' => '公告',
        'lottery'      => '抽签活动',
        'wheel'        => '抽奖场次',
        'airdrop'      => '发放任务',
        'whitelist'    => '白名单',
        'roster'       => '名单',
    ];

    /**
     * 软删除公共入口：写快照 + 删主表行（供 Base::del 与各控制器调用）
     * @param Model  $model 业务模型
     * @param string $type trash_type（控制器短名小写）
     * @param array  $ids 主键集合
     * @param string $adminName 操作人
     * @return int 实际入站条数
     */
    public static function softIn(Model $model, string $type, array $ids, string $adminName = ''): int
    {
        if (!$ids) {
            return 0;
        }
        $pk    = $model->getPk();
        // 存不含前缀的表名（restore 时 Db::name() 会自动补前缀）
        $table = $model->getTable();
        $prefix = (string) config('database.connections.mysql.prefix');
        if ($prefix !== '' && str_starts_with($table, $prefix)) {
            $table = substr($table, strlen($prefix));
        }
        $rows  = $model->where($pk, 'in', $ids)->select()->toArray();
        if (count($rows) === 0) {
            return 0;
        }
        $typeName  = self::TYPE_NAMES[$type] ?? $type;
        $now       = time();
        $tableFields = array_flip($model->getTableFields());
        $nameIdx  = ['name', 'title', 'nickname', 'mobile', 'sn'];
        foreach ($rows as $row) {
            $name = '';
            foreach ($nameIdx as $field) {
                if (isset($row[$field]) && $row[$field] !== '') {
                    $name = (string) $row[$field];
                    break;
                }
            }
            // 快照仅保留真实表字段（剥离模型 getter 追加的计算字段）
            $snapshot = array_intersect_key($row, $tableFields);
            self::create([
                'trash_type' => $type,
                'type_name'  => $typeName,
                'ref_table'  => $table,
                'ref_id'     => (int) $row[$pk],
                'name'       => $name !== '' ? $name : ('#' . $row[$pk]),
                'payload'    => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                'admin_name' => $adminName,
                'deleted_at' => $now,
            ]);
        }
        $model->where($pk, 'in', $ids)->delete();
        return count($rows);
    }
}
