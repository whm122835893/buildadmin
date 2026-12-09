<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 签到阶梯奖励规则模型
 * 数据表：nft_checkin_rule
 */
class CheckinRule extends Model
{
    protected $name = 'nft_checkin_rule';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';
}
