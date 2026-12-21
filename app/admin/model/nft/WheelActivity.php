<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 抽奖转盘活动模型
 * 数据表：nft_wheel_activity
 */
class WheelActivity extends Model
{
    protected $name = 'nft_wheel_activity';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';
}
