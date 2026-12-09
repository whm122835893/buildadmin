<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 抽奖中奖记录模型
 * 数据表：nft_wheel_record
 */
class WheelRecord extends Model
{
    protected $name = 'nft_wheel_record';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = false;

    public function prize()
    {
        return $this->belongsTo(WheelPrize::class, 'prize_id');
    }

    public function user()
    {
        return $this->belongsTo(\app\admin\model\User::class, 'user_id');
    }
}
