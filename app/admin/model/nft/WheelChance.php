<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 抽奖次数流水模型
 * 数据表：nft_wheel_chance
 */
class WheelChance extends Model
{
    protected $name = 'nft_wheel_chance';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = false;

    public function user()
    {
        return $this->belongsTo(\app\admin\model\User::class, 'user_id');
    }
}
