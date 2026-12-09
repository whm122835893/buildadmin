<?php

namespace app\admin\validate\nft;

use think\Validate;

class Airdrop extends Validate
{
    protected $failException = true;

    protected $rule = [
        'title' => 'require',
    ];

    protected $message = [];

    protected $field = [];
}
