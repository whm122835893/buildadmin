<?php

namespace app\admin\model\nft;

use app\admin\model\User;
use think\exception\ValidateException;
use think\facade\Db;
use think\Model;
use think\model\relation\BelongsTo;

/**
 * Consignment 模型
 * 数据表：nft_consignment
 */
class Consignment extends Model
{
    protected $name = 'nft_consignment';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class, 'collection_id');
    }

    /**
     * 新增前：自动生成寄售单号 + 业务校验（持有人/锁定态/重复寄售）
     */
    protected static function onBeforeInsert($model): bool
    {
        if (empty($model->sn)) {
            $model->sn = 'CS' . date('YmdHis') . mt_rand(100, 999);
        }
        $uc = Db::name('nft_user_collection')->where('id', (int)$model->user_collection_id)->find();
        if (!$uc) {
            throw new ValidateException('用户藏品不存在，无法创建寄售单');
        }
        // 自动补全寄售人与藏品
        if (empty($model->user_id)) {
            $model->user_id = $uc['user_id'];
        }
        if (empty($model->collection_id)) {
            $model->collection_id = $uc['collection_id'];
        }
        if ($model->user_id != $uc['user_id']) {
            throw new ValidateException('寄售人不是该藏品持有人');
        }
        if ($uc['status'] != 'normal' || $uc['is_locked']) {
            throw new ValidateException('藏品当前状态不可寄售（锁定/已转让/已销毁）');
        }
        $dup = Db::name('nft_consignment')
            ->where('user_collection_id', $uc['id'])
            ->where('status', 'in', ['pending', 'onsale'])
            ->find();
        if ($dup) {
            throw new ValidateException('该藏品已有进行中的寄售单（' . $dup['sn'] . '）');
        }
        return true;
    }
}
