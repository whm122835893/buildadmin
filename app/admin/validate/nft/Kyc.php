<?php

namespace app\admin\validate\nft;

use think\Validate;

class Kyc extends Validate
{
    protected $failException = true;

    protected $rule = [
        'real_name' => 'require',
    ];

    protected $message = [];

    protected $field = [];
}
