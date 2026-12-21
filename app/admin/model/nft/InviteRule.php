<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 邀请阶梯奖励规则模型
 * 数据表：nft_invite_rule
 */
class InviteRule extends Model
{
    protected $name = 'nft_invite_rule';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';
}
