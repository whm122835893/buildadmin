<?php

namespace app\admin\validate\nft;

use think\Validate;

class Usercollection extends Validate
{
    protected $failException = true;

    protected $rule = [
        // 无强制校验字段
    ];

    protected $message = [];

    protected $field = [];
}
