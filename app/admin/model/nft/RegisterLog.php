<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 注册礼发放记录模型
 * 数据表：nft_register_log
 */
class RegisterLog extends Model
{
    protected $name = 'nft_register_log';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = false;
}
