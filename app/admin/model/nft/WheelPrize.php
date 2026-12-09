<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 抽奖奖池模型
 * 数据表：nft_wheel_prize
 */
class WheelPrize extends Model
{
    protected $name = 'nft_wheel_prize';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';
}
