<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * Category 模型
 * 数据表：nft_category
 */
class Category extends Model
{
    protected $name = 'nft_category';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';
}
