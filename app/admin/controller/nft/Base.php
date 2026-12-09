<?php

namespace app\admin\controller\nft;

use app\common\controller\Backend;
use app\admin\model\nft\OperLog;
use app\admin\model\nft\StockLog;
use app\admin\model\nft\Trash;
use think\exception\HttpResponseException;
use think\facade\Db;

/**
 * NFT 模块基类控制器
 *
 * 统一为框架自带的 添加/编辑/删除 写操作记录审计日志。
 * 实现方式：捕获框架 success()/error() 抛出的 HttpResponseException，
 * 仅当响应 code=1（操作真实成功）时写入 ba_oper_log，不改变框架原有行为。
 * 各控制器的自定义操作（发售/审核/开奖等）在方法内显式调用 OperLog::record。
 */
class Base extends Backend
{
    /**
     * 控制器短名 → 日志模块名映射
     */
    protected array $logModuleMap = [
        'Collection'     => '藏品管理',
        'Category'       => '藏品分类',
        'Series'         => '藏品系列',
        'Order'          => '订单管理',
        'Usercollection' => '用户藏品',
        'Airdrop'        => '空投管理',
        'AirdropLog'     => '空投记录',
        'Lottery'        => '抽签管理',
        'LotteryLog'     => '申购记录',
        'Consignment'    => '寄售市场',
        'Transfer'       => '转赠管理',
        'Kyc'            => '实名认证',
        'Merge'          => '合成管理',
        'MergeLog'       => '合成记录',
        'Chain'          => '链上记录',
        'Rights'         => '权益管理',
        'RightsLog'      => '核销记录',
        'Whitelist'      => '优先购白名单',
        'Banner'         => '轮播图管理',
        'Announcement'   => '公告管理',
        'Sign'           => '签到管理',
        'Invite'         => '邀请管理',
        'Dashboard'      => '数据看板',
        'Operlog'        => '日志审计',
        'Activity'       => '活动中心',
        'Register'       => '注册活动',
        'Wheel'          => '抽奖转盘',
        'WheelLog'       => '中奖记录',
        'WheelChance'    => '抽奖次数',
        'Buyorder'       => '求购单',
        'User'           => '用户管理',
        'Wallet'         => '钱包流水',
        'Setting'        => '运营参数',
        'Cleanup'        => '数据清理',
        'Agreement'      => '协议管理',
        'Thirdparty'     => '支付渠道',
        'Session'        => '活动场次',
        'Swap'           => '藏品置换',
        'Stocklog'       => '库存流水',
        'Blindbox'       => '盲盒管理',
        'Trash'          => '回收站',
    ];

    /**
     * 删除是否走软删除（入回收站，可恢复）。
     * 开启后 Base::del 不再硬删，由回收站统一管理；子控制器已有的删除拦截逻辑仍先行生效。
     */
    protected bool $softDelete = false;

    protected function logModule(): string
    {
        $short = substr(static::class, (int) strrpos(static::class, '\\') + 1);
        return $this->logModuleMap[$short] ?? $short;
    }

    /**
     * 覆写请求数据（统一处理双重转义）
     * 全局过滤器（app/Request.php $filter）已在 post() 时转义一次；
     * withPost 后框架内部再读 post() 会应用第二次过滤，导致引号等特殊字符
     * 双重转义落库（如 &quot; → &amp;quot;）。因此覆写前必须先解码还原原文，
     * 让第二次过滤恰好转义一次，落库保持单层转义，模型 getter 读取时解码还原。
     */
    protected function withPostRaw(array $data): void
    {
        array_walk_recursive($data, function (&$v) {
            if (is_string($v)) {
                $v = htmlspecialchars_decode_improve($v);
            }
        });
        $this->request->withPost($data);
    }

    /**
     * 判断框架抛出的响应是否为成功（code=1）
     */
    protected function isSuccessful(HttpResponseException $e): bool
    {
        $data = $e->getResponse()->getData();
        return is_array($data) && (int) ($data['code'] ?? 0) === 1;
    }

    /**
     * 取当前请求的目标行名称（name 优先，其次 title；模型无对应字段时返回空串）
     */
    protected function rowNames(array $ids): string
    {
        if (!$ids) {
            return '';
        }
        $pk = $this->model->getPk();
        // 仅在模型确实存在对应字段时取名称，订单/日志类表无 name/title 字段
        $fields = array_flip($this->model->getTableFields());
        $names = [];
        foreach (['name', 'title'] as $field) {
            if (isset($fields[$field])) {
                $names = $this->model->where($pk, 'in', $ids)->column($field);
                break;
            }
        }
        return implode('、', $names);
    }

    public function add(): void
    {
        try {
            parent::add();
        } catch (HttpResponseException $e) {
            if ($this->isSuccessful($e)) {
                $data   = $this->request->post();
                $detail = strval($data['name'] ?? $data['title'] ?? '');
                $newId  = (int) ($this->model->id ?? 0);
                OperLog::record($this->logModule(), '添加', $newId ? 'id#' . $newId : '', $detail);
            }
            throw $e;
        }
    }

    public function edit(): void
    {
        try {
            parent::edit();
        } catch (HttpResponseException $e) {
            if ($this->isSuccessful($e)) {
                $pk     = $this->model->getPk();
                $id     = $this->request->param($pk);
                $data   = $this->request->post();
                $detail = strval($data['name'] ?? $data['title'] ?? '');
                OperLog::record($this->logModule(), '编辑', $pk . '#' . $id, $detail);
            }
            throw $e;
        }
    }

    public function del(): void
    {
        $ids = $this->request->param('ids/a', []);
        if ($this->softDelete && $ids) {
            $names = $this->rowNames(is_array($ids) ? $ids : []);
            $count = Trash::softIn($this->model, strtolower(substr(static::class, (int) strrpos(static::class, '\\') + 1)), is_array($ids) ? $ids : [], $this->adminName());
            if ($count === 0) {
                $this->error('记录不存在或已被删除');
            }
            OperLog::record($this->logModule(), '删除(入回收站)', $this->model->getPk() . '#' . implode(',', (array) $ids), $names . '，共 ' . $count . ' 条');
            $this->success('已移入回收站，可在回收站恢复', ['count' => $count]);
        }
        $names = $this->rowNames(is_array($ids) ? $ids : []);
        try {
            parent::del();
        } catch (HttpResponseException $e) {
            if ($this->isSuccessful($e)) {
                OperLog::record($this->logModule(), '删除', $this->model->getPk() . '#' . implode(',', (array) $ids), $names);
            }
            throw $e;
        }
    }

    /**
     * 当前管理员名称（Auth 魔术方法代理拿不到实体，走 Admin 表查询）
     */
    protected function adminName(): string
    {
        $admin = Db::name('admin')->where('id', $this->auth->id)->find();
        return $admin['nickname'] ?? ($admin['username'] ?? '管理员');
    }

    /**
     * 输出 CSV 下载流（带 BOM，Excel 直开不乱码；同步写审计日志）
     * @param string $filename 文件名（不含扩展名与日期）
     * @param array  $headers  表头（一维数组）
     * @param array  $rows     行数据（二维数组，与表头对齐）
     * @param int    $maxRows  导出上限
     */
    protected function exportCsv(string $filename, array $headers, array $rows, int $maxRows = 5000): void
    {
        if (count($rows) > $maxRows) {
            $rows = array_slice($rows, 0, $maxRows);
        }
        $count = count($rows);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '_' . date('Ymd') . '.csv"');
        header('Cache-Control: no-store');
        echo "\xEF\xBB\xBF";
        $fp = fopen('php://output', 'w');
        fputcsv($fp, $headers);
        foreach ($rows as $row) {
            fputcsv($fp, $row);
        }
        fclose($fp);
        OperLog::record('数据导出', $this->logModule(), $filename, '导出 ' . $count . ' 条');
        exit;
    }

    /**
     * 统一奖励发放（P2 活动体系公共能力，对齐 houtai 奖励类型标准）
     * 奖励类型：1=抽奖次数(转盘通用次数 activity_id=0) 2=藏品(扣库存+链上记录) 3=优先购资格(白名单+次数备注)
     * 返回奖励快照文案（用于发放记录展示）
     */
    protected function grantReward(int $userId, int $rewardType, int $num, int $collectionId = 0, int $preCollectionId = 0, int $chanceSource = 7, string $ref = ''): string
    {
        if ($num <= 0) {
            return '';
        }
        if ($rewardType === 1) {
            // 抽奖次数：写通用次数流水（activity_id=0），试抽时优先扣通用次数
            Db::name('nft_wheel_chance')->insert([
                'user_id'     => $userId,
                'activity_id' => 0,
                'num'         => $num,
                'source'      => max(1, $chanceSource),
                'ref'         => $ref ?: '活动奖励发放',
                'createtime'  => time(),
            ]);
            return '抽奖次数x' . $num;
        }

        if ($rewardType === 2) {
            // 藏品：逐份发放（扣库存 + 持仓 + 链上记录），原子扣减防超发
            $collection = Db::name('nft_collection')->where('id', $collectionId)->find();
            if (!$collection) {
                $this->error('奖励藏品不存在');
            }
            $affected = Db::name('nft_collection')
                ->where('id', $collectionId)
                ->where('stock', '>=', $num)
                ->dec('stock', $num)
                ->update();
            if (!$affected) {
                $this->error('奖励藏品「' . $collection['name'] . '」库存不足');
            }
            StockLog::record($collectionId, 5, $num, '活动奖励发放' . ($ref ? '：' . $ref : ''));
            for ($i = 0; $i < $num; $i++) {
                $tokenId = '0x' . bin2hex(random_bytes(16));
                $ucId = Db::name('nft_user_collection')->insertGetId([
                    'user_id'       => $userId,
                    'collection_id' => $collectionId,
                    'series_id'     => (int) ($collection['series_id'] ?: 0),
                    'token_id'      => $tokenId,
                    'chain_address' => $collection['chain_address'] ?? '',
                    'source'        => 'reward',
                    'quantity'      => 1,
                    'status'        => 'normal',
                    'createtime'    => time(),
                    'updatetime'    => time(),
                ]);
                Db::name('nft_chain_log')->insert([
                    'type'             => 'transfer',
                    'collection_id'    => $collectionId,
                    'user_id'          => $userId,
                    'token_id'         => $tokenId,
                    'contract_address' => $collection['chain_address'] ?? '',
                    'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                    'block_number'     => random_int(1000000, 9999999),
                    'status'           => 'success',
                    'chain_response'   => json_encode(['user_collection_id' => $ucId, 'reward' => true], JSON_UNESCAPED_UNICODE),
                    'remark'           => '活动奖励发放' . ($ref ? '：' . $ref : ''),
                    'createtime'       => time(),
                    'updatetime'       => time(),
                ]);
            }
            return $collection['name'] . 'x' . $num;
        }

        if ($rewardType === 3) {
            // 优先购资格：写入优先购白名单（remark 注明奖励次数），未发售藏品可预配置
            $collection = Db::name('nft_collection')->where('id', $preCollectionId)->find();
            if (!$collection) {
                $this->error('优先购目标藏品不存在');
            }
            $exists = Db::name('nft_whitelist')
                ->where('user_id', $userId)
                ->where('collection_id', $preCollectionId)
                ->find();
            if (!$exists) {
                Db::name('nft_whitelist')->insert([
                    'user_id'       => $userId,
                    'collection_id' => $preCollectionId,
                    'remark'        => '活动奖励发放' . ($ref ? '：' . $ref : '') . '，可用 ' . $num . ' 次',
                    'status'        => 'normal',
                    'createtime'    => time(),
                    'updatetime'    => time(),
                ]);
            }
            return $collection['name'] . '优先购资格x' . $num . '次';
        }

        $this->error('未知奖励类型');
    }
}
