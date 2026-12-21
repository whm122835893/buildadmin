<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * Banner 模型
 * 数据表：nft_banner
 */
class Banner extends Model
{
    protected $name = 'nft_banner';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';
}
