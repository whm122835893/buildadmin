<?php

namespace app\admin\model\nft;

use app\admin\model\User;
use think\model\relation\BelongsTo;
use think\Model;

/**
 * Sign 模型
 * 数据表：nft_sign_log
 */
class Sign extends Model
{
    protected $name = 'nft_sign_log';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
