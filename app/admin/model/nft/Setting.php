<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 运营参数模型
 * 数据表：nft_setting（分组：brand=品牌 trade=交易 activity=活动 reward=奖励）
 */
class Setting extends Model
{
    protected $name = 'nft_setting';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';
}
