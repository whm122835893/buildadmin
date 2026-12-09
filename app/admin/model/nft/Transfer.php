<?php

namespace app\admin\model\nft;

use app\admin\model\User;
use think\exception\ValidateException;
use think\facade\Db;
use think\Model;
use think\model\relation\BelongsTo;

/**
 * Transfer 模型
 * 数据表：nft_transfer
 */
class Transfer extends Model
{
    protected $name = 'nft_transfer';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    /**
     * 新增前：自动生成转赠单号 + 业务校验（持有人/锁定态/自转赠）
     */
    protected static function onBeforeInsert($model): bool
    {
        if (empty($model->sn)) {
            $model->sn = 'TR' . date('YmdHis') . mt_rand(100, 999);
        }
        $uc = Db::name('nft_user_collection')->where('id', (int)$model->user_collection_id)->find();
        if (!$uc) {
            throw new ValidateException('用户藏品不存在，无法创建转赠申请');
        }
        if ($model->from_user_id != $uc['user_id']) {
            throw new ValidateException('发起人不是该藏品持有人');
        }
        if ($model->to_user_id == $model->from_user_id) {
            throw new ValidateException('不能转赠给自己');
        }
        if ($uc['status'] != 'normal' || $uc['is_locked']) {
            throw new ValidateException('藏品当前状态不可转赠（寄售锁定/已转让/已销毁）');
        }
        return true;
    }
}
