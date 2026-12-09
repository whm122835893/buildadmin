<?php

namespace app\admin\model\nft;

use app\admin\model\User;
use think\model\relation\BelongsTo;
use think\Model;

/**
 * RightsLog 模型
 * 数据表：nft_rights_log
 */
class RightsLog extends Model
{
    protected $name = 'nft_rights_log';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function rights(): BelongsTo
    {
        return $this->belongsTo(Rights::class, 'rights_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
