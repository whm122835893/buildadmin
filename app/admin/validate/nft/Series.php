<?php

namespace app\admin\validate\nft;

use think\Validate;

class Series extends Validate
{
    protected $failException = true;

    protected $rule = [
        'name' => 'require',
    ];

    protected $message = [];

    protected $field = [];
}
