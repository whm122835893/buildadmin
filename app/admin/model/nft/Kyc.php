<?php

namespace app\admin\model\nft;

use app\admin\model\User;
use think\model\relation\BelongsTo;
use think\Model;

/**
 * Kyc 模型
 * 数据表：nft_kyc
 */
class Kyc extends Model
{
    protected $name = 'nft_kyc';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
