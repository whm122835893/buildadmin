<?php

namespace app\admin\model\nft;

use app\admin\model\User;
use think\model\relation\BelongsTo;
use think\Model;

/**
 * LotteryLog 模型
 * 数据表：nft_lottery_log
 */
class LotteryLog extends Model
{
    protected $name = 'nft_lottery_log';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function lottery(): BelongsTo
    {
        return $this->belongsTo(Lottery::class, 'lottery_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
