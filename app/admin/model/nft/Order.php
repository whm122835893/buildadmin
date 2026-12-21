<?php

namespace app\admin\model\nft;

use app\admin\model\User;
use think\exception\ValidateException;
use think\facade\Db;
use think\Model;
use think\model\relation\BelongsTo;

/**
 * Order 模型
 * 数据表：nft_order
 */
class Order extends Model
{
    protected $name = 'nft_order';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class, 'collection_id');
    }

    /**
     * 新增前：自动生成订单号 + 校验并扣减库存（与取消/退款回滚库存对称，防止库存虚增）
     */
    protected static function onBeforeInsert($model): bool
    {
        if (empty($model->order_no)) {
            $model->order_no = 'NO' . date('YmdHis') . mt_rand(100, 999);
        }
        $quantity = max(1, (int)($model->quantity ?: 1));
        $model->quantity = $quantity;
        // 金额自动补全
        $model->total_price = $model->total_price > 0 ? $model->total_price : round((float)$model->price * $quantity, 2);
        $model->pay_price   = $model->pay_price > 0 ? $model->pay_price : $model->total_price;

        $collection = Db::name('nft_collection')->where('id', (int)$model->collection_id)->find();
        if (!$collection) {
            throw new ValidateException('藏品不存在，无法创建订单');
        }
        // 原子扣减库存，防止超卖
        $affected = Db::name('nft_collection')
            ->where('id', $collection['id'])
            ->where('stock', '>=', $quantity)
            ->dec('stock', $quantity)
            ->update();
        if (!$affected) {
            throw new ValidateException('库存不足，藏品「' . $collection['name'] . '」仅剩 ' . (int)$collection['stock'] . ' 件');
        }
        // 库存动账流水（订单扣减）
        \app\admin\model\nft\StockLog::record((int) $collection['id'], 6, $quantity, '订单 ' . ($model->order_no ?: '-'));
        return true;
    }
}
