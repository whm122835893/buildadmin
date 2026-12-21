<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Collection as CollectionModel;
use app\admin\model\nft\OperLog;
use app\common\controller\Backend;

/**
 * 藏品管理
 */
class Collection extends Base
{
    /**
     * @var object
     * @phpstan-var CollectionModel
     */
    protected bool $softDelete = true;

    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime', 'sold_count', 'minted_count'];

    protected string|array $quickSearchField = 'id,name,creator';

    protected string|array $defaultSortField = 'weigh,desc';

    protected array $withJoinTable = ['category', 'series'];

    // 第15批：开启模型验证（对齐 houtai 必填标准，规则见 validate/nft/Collection）
    protected bool $modelValidate = true;

    protected bool $modelSceneValidate = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new CollectionModel();
    }

    /**
     * 新增/编辑统一做时间窗口校验前置（参照 houtai 标准）
     */
    public function add(): void
    {
        if ($this->request->isPost()) {
            $post = $this->normalizePreRule($this->request->post());
            $this->checkBusinessRules($post, null);
            $this->checkSaleWindow($post);
            $this->withPostRaw($post);
        }
        parent::add();
    }

    public function edit(): void
    {
        $id  = $this->request->param('id/d', 0);
        $row = $this->model->where('id', $id)->find();
        if ($this->request->isPost()) {
            if (!$row) {
                $this->error(__('Record not found'));
            }
            $post = $this->normalizePreRule($this->request->post());
            $this->checkBusinessRules($post, $row);
            $this->checkSaleWindow($post);
            $this->withPostRaw($post);
        }
        parent::edit();
    }

    /**
     * 业务一致性校验（对齐 houtai buildSaleFields/buildPreFields）：
     * 发行方必填、寄售限价联动、编辑发行量≥已售、优先购凭证存在性与必填
     */
    private function checkBusinessRules(array $data, ?object $row): void
    {
        // 发行方必填
        if (empty(trim((string) ($data['creator'] ?? '')))) {
            $this->error('请输入发行方');
        }
        // 发行量必须大于 0（对齐 houtai add/edit 共同校验）
        if (isset($data['stock']) && (int) $data['stock'] <= 0) {
            $this->error('发行量必须大于 0');
        }
        // 开启寄售必须设置寄售限价上限；下限必须小于上限（0 = 不限下限）
        if ((int) ($data['consign_open'] ?? 0) === 1) {
            $max = (float) ($data['consign_price_max'] ?? 0);
            $min = (float) ($data['consign_price_min'] ?? 0);
            if ($max <= 0) {
                $this->error('开启寄售必须设置寄售限价上限');
            }
            if ($min > 0 && $min >= $max) {
                $this->error('寄售限价下限必须小于上限');
            }
        }
        // 编辑：发行量不能小于已售数量，防止出现 sold_count > stock 的矛盾数据
        if ($row && isset($data['stock']) && (int) $data['stock'] < (int) $row->sold_count) {
            $this->error("发行量（{$data['stock']}）不能小于已售数量（{$row->sold_count}）");
        }
        // 优先购凭证：type=1 凭证藏品必须真实存在；type=2 必须填写白名单用户ID
        $preType = (int) ($data['pre_rule_type'] ?? 0);
        if ($preType === 1) {
            $value = trim((string) ($data['pre_rule_value'] ?? ''));
            if ($value === '') {
                $this->error('优先购：请选择凭证藏品');
            }
            $cids = array_filter(array_map('intval', explode(',', $value)));
            if (!$cids || CollectionModel::where('id', 'in', $cids)->count() < count($cids)) {
                $this->error('优先购：凭证藏品不存在');
            }
        } elseif ($preType === 2 && empty(trim((string) ($data['pre_rule_value'] ?? '')))) {
            $this->error('优先购：请填写白名单用户ID');
        }
    }

    /**
     * 优先购凭证藏品多选值归一化（前端多选提交数组，落库逗号分隔字符串）
     */
    private function normalizePreRule(array $data): array
    {
        if (isset($data['pre_rule_value']) && is_array($data['pre_rule_value'])) {
            $data['pre_rule_value'] = implode(',', array_filter(array_map('strval', $data['pre_rule_value'])));
        }
        // 时间字段归一化：前端 datetime 字符串 → 时间戳（int 字段直接落库会被截断）
        foreach (['start_time', 'end_time', 'pre_sale_time'] as $field) {
            if (isset($data[$field]) && $data[$field] !== null && $data[$field] !== '' && !is_numeric($data[$field])) {
                $ts = strtotime((string) $data[$field]);
                if ($ts === false) {
                    $this->error('时间格式错误');
                }
                $data[$field] = $ts;
            }
        }
        return $data;
    }

    /**
     * 校验发售时间窗口 + 优先购窗口配置（参照 houtai 标准：把不可能配置出错误状态）
     */
    private function checkSaleWindow(array $data): void
    {
        $toTs = function ($v): int {
            if ($v === null || $v === '' || $v === 0) {
                return 0;
            }
            return is_numeric($v) ? (int) $v : (int) strtotime((string) $v);
        };
        $start = $toTs($data['start_time'] ?? 0);
        $end   = $toTs($data['end_time'] ?? 0);
        if ($start > 0 && $end > 0 && $end <= $start) {
            $this->error('发售结束时间必须晚于开售时间');
        }
        $preType = (int) ($data['pre_rule_type'] ?? 0);
        $preTime = $toTs($data['pre_sale_time'] ?? 0);
        if ($preType > 0) {
            if ($preTime <= 0) {
                $this->error('启用优先购必须设置优先购开始时间');
            }
            if ($start > 0 && $preTime >= $start) {
                $this->error('优先购开始时间必须早于开售时间');
            }
            if ($preType === 1 && empty(trim((string) ($data['pre_rule_value'] ?? '')))) {
                $this->error('持有指定藏品模式必须选择凭证藏品');
            }
            if ((int) ($data['pre_limit'] ?? 0) < 1) {
                $this->error('优先购窗口内每人限购数量至少为 1');
            }
        }
    }

    /**
     * 删除校验（对齐 houtai 引用拦截全集）：有业务引用/用户持有/仍在发售中的藏品禁止删除
     */
    public function del(): void
    {
        $ids = $this->request->param('ids/a', []);
        if (!$ids) {
            $this->error('请选择要删除的藏品');
        }
        foreach ($ids as $cid) {
            $cid  = (int) $cid;
            $name = $this->model->where('id', $cid)->value('name') ?: ('藏品#' . $cid);
            $refs = [];
            if (Db::name('nft_user_collection')->where('collection_id', $cid)->count()) {
                $refs[] = '持仓';
            }
            if (Db::name('nft_order')->where('collection_id', $cid)->count()) {
                $refs[] = '订单';
            }
            if (Db::name('nft_consignment')->where('collection_id', $cid)->count()) {
                $refs[] = '寄售挂单';
            }
            if (Db::name('nft_buy_order')->where('collection_id', $cid)->count()) {
                $refs[] = '求购单';
            }
            if (Db::name('nft_lottery')->where('collection_id', $cid)->count()) {
                $refs[] = '抽签发售';
            }
            if (Db::name('nft_airdrop')->where('target_type', 1)->where('collection_id', $cid)->count()) {
                $refs[] = '定向发放';
            }
            if (Db::name('nft_blindbox_prize')->where('collection_id', $cid)->count()) {
                $refs[] = '盲盒奖池';
            }
            if (Db::name('nft_wheel_prize')->where('collection_id', $cid)->count()) {
                $refs[] = '抽奖活动';
            }
            if (Db::name('nft_merge')->where('result_collection_id', $cid)->count()
                || Db::name('nft_merge')->whereLike('cost_items', '%"collection_id":' . $cid . '%')->count()) {
                $refs[] = '合成活动';
            }
            if (Db::name('nft_invite_rule')->where('collection_id|pre_collection_id', $cid)->count()) {
                $refs[] = '邀请有礼';
            }
            if (Db::name('nft_checkin_rule')->where('collection_id|pre_collection_id', $cid)->count()) {
                $refs[] = '签到活动';
            }
            if (Db::name('nft_swap')->where('out_collection_id|in_collection_id', $cid)->count()) {
                $refs[] = '藏品置换';
            }
            if (\app\admin\model\nft\Setting::where('name', 'in', ['rg_collection_id', 'rg_pre_collection_id', 'rg_inviter_collection_id'])
                ->where('value', (string) $cid)->count()) {
                $refs[] = '注册活动';
            }
            if (count($refs)) {
                $this->error("藏品「{$name}」被 " . implode('、', $refs) . " 引用，请先解除引用再删除");
            }
        }
        $onSaleIds = $this->model->where('id', 'in', $ids)->where('sale_status', 'on_sale')->column('id');
        if ($onSaleIds) {
            $names = $this->model->where('id', 'in', $onSaleIds)->column('name');
            $this->error('藏品「' . implode('、', $names) . '」仍在发售中，请先下架或停止发售后再删除');
        }
        parent::del();
    }

    /**
     * 批量发售（校验库存与售价；支持售罄后重新开售）
     */
    public function onsale(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要发售的藏品');
        }
        $rows = $this->model->where('id', 'in', $ids)
            ->where('sale_status', 'in', ['not_started', 'sold_out'])->select();
        if ($rows->isEmpty()) {
            $this->error('所选藏品均不是「未开始」或「已售罄」状态，无法发售');
        }
        foreach ($rows as $row) {
            if ((int)$row->stock <= 0) {
                $this->error('藏品「' . $row->name . '」库存为 0，请先铸造补货后再发售');
            }
            if ((float)$row->price <= 0) {
                $this->error('藏品「' . $row->name . '」售价为 0，请先设置售价');
            }
            // 时间窗口校验前置：结束时间已过的藏品不允许直接开售
            if ($row->end_time && (int)$row->end_time <= time()) {
                $this->error('藏品「' . $row->name . '」的发售结束时间已过，请先在编辑中调整结束时间');
            }
        }
        $count = 0;
        foreach ($rows as $row) {
            // 发售时保留预配置的未来开售时间（优先购窗口 = 优先购开始 ~ 开售时间），未配置才取当前时间
            $startTs = (int)$row->start_time;
            $update  = ['sale_status' => 'on_sale', 'updatetime' => time()];
            if ($startTs <= 0 || $startTs <= time()) {
                $update['start_time'] = time();
            }
            $this->model->where('id', $row->id)->update($update);
            $count++;
        }
        OperLog::record('藏品管理', '发售', '藏品#' . implode(',', $ids), '共发售 ' . $count . ' 件');
        $this->success('操作成功，共发售 ' . $count . ' 件藏品');
    }

    /**
     * 停止发售（对齐 houtai soldout）：发售中 → 已售罄
     * C 端停止购买入口并显示「已售罄」，未售库存不再开放；可重新开售（发售按钮已支持售罄重开）
     */
    public function soldout(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要停止发售的藏品');
        }
        $rows = $this->model->where('id', 'in', $ids)->where('sale_status', 'on_sale')->select();
        if ($rows->isEmpty()) {
            $this->error('所选藏品均不是「发售中」状态，无法停止发售');
        }
        foreach ($rows as $row) {
            $row->save(['sale_status' => 'sold_out', 'updatetime' => time()]);
            OperLog::record('藏品管理', '停止发售', '藏品#' . $row->id, $row->name . '，已售 ' . (int) $row->sold_count . '/' . (int) $row->stock . '，置为已售罄');
        }
        $this->success('操作成功，共停止发售 ' . count($rows) . ' 件藏品');
    }

    /**
     * 批量下架（发售中/已售罄均可手动下架，售罄藏品不下架则持续展示）
     */
    public function offline(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要下架的藏品');
        }
        $count = $this->model->where('id', 'in', $ids)
            ->where('sale_status', 'in', ['on_sale', 'sold_out'])
            ->update(['sale_status' => 'ended', 'end_time' => time(), 'updatetime' => time()]);
        OperLog::record('藏品管理', '下架', '藏品#' . implode(',', $ids), '共下架 ' . $count . ' 件');
        $this->success('操作成功，共下架 ' . $count . ' 件藏品');
    }

    /**
     * 批量铸造（写入链上记录并回填 TokenID）
     */
    public function mint(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要铸造的藏品');
        }
        $rows = $this->model->where('id', 'in', $ids)->select();
        $count = 0;
        Db::startTrans();
        try {
            foreach ($rows as $row) {
                if ($row->token_id) {
                    continue;
                }
                $tokenId = '0x' . bin2hex(random_bytes(16));
                $row->save([
                    'token_id'       => $tokenId,
                    'chain_address'  => $row->chain_address ?: '0x' . bin2hex(random_bytes(20)),
                    'minted_count'   => (int)$row->minted_count + 1,
                    // 铸造同步增加可售库存
                    'stock'          => (int)$row->stock + 1,
                ]);
                \app\admin\model\nft\StockLog::record((int) $row->id, 8, 1, '铸造补库存：' . $row->name);
                Db::name('nft_chain_log')->insert([
                    'type'             => 'mint',
                    'collection_id'    => $row->id,
                    'user_id'          => 0,
                    'token_id'         => $tokenId,
                    'contract_address' => $row->chain_address,
                    'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                    'block_number'     => random_int(1000000, 9999999),
                    'status'           => 'success',
                    'chain_response'   => json_encode(['minted' => true, 'token_id' => $tokenId], JSON_UNESCAPED_UNICODE),
                    'remark'           => '后台批量铸造',
                    'createtime'       => time(),
                    'updatetime'       => time(),
                ]);
                $count++;
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('铸造失败：' . $e->getMessage());
        OperLog::record('藏品管理', '铸造', '藏品#' . implode(',', $ids), '共铸造 ' . $count . ' 件');
        }
        $this->success('铸造成功，共铸造 ' . $count . ' 件藏品');
    }

    /**
     * Excel/CSV 批量导入藏品（对齐 houtai 528721e：零依赖解析+模板列+坏行回报）
     * 模板列：藏品名称*,分类*,发行方*,封面链接,售价(元)*,市场价(元),发行量*,详情,可转赠(是/否),发售时间,发售结束时间
     * 导入后藏品为「未发售」状态，需手动开售
     */
    public function import(): void
    {
        $file = $this->request->file('file');
        if (!$file) {
            $this->error('请选择要导入的表格文件');
        }
        try {
            $rows = \app\common\library\ImportReader::read($file->getPathname(), $file->getOriginalName());
        } catch (Throwable $e) {
            $this->error($e->getMessage());
        }
        if (count($rows) < 2) {
            $this->error('表格除表头外至少需要 1 行数据');
        }
        if (count($rows) > 1001) {
            $this->error('单次导入上限 1000 行');
        }

        $catMap = \app\admin\model\nft\Category::column('id', 'name');
        $now = time();
        $ok = 0;
        $errors = [];
        $insert = [];
        foreach (array_slice($rows, 1) as $i => $row) {
            $line = $i + 2; // 含表头的真实行号
            $get = fn (int $idx): string => trim((string) ($row[$idx] ?? ''));
            [$name, $catName, $creator, $image, $price, $marketPrice, $stock, $detail, $resale, $saleTime, $saleEndTime] = [
                $get(0), $get(1), $get(2), $get(3), $get(4), $get(5), $get(6), $get(7), $get(8), $get(9), $get(10),
            ];

            if ($name === '') {
                $errors[] = "第{$line}行：藏品名称不能为空";
                continue;
            }
            if ($catName === '' || !isset($catMap[$catName])) {
                $errors[] = "第{$line}行：分类「{$catName}」不存在，请先在分类管理中创建";
                continue;
            }
            if ($creator === '') {
                $errors[] = "第{$line}行：发行方不能为空";
                continue;
            }
            if ($price === '' || !is_numeric($price) || (float) $price <= 0) {
                $errors[] = "第{$line}行：售价必须为大于 0 的数字";
                continue;
            }
            if ($marketPrice !== '' && (!is_numeric($marketPrice) || (float) $marketPrice < 0)) {
                $errors[] = "第{$line}行：市场价必须为不小于 0 的数字";
                continue;
            }
            if ($stock === '' || (int) $stock < 1) {
                $errors[] = "第{$line}行：发行量必须为大于 0 的整数";
                continue;
            }
            $saleTs = $saleTime !== '' ? strtotime($saleTime) : 0;
            if ($saleTime !== '' && !$saleTs) {
                $errors[] = "第{$line}行：发售时间格式无法识别（示例 2026-12-01 10:00）";
                continue;
            }
            $saleEndTs = $saleEndTime !== '' ? strtotime($saleEndTime) : 0;
            if ($saleEndTime !== '' && !$saleEndTs) {
                $errors[] = "第{$line}行：发售结束时间格式无法识别";
                continue;
            }
            if ($saleTs && $saleEndTs && $saleEndTs <= $saleTs) {
                $errors[] = "第{$line}行：发售结束时间必须晚于发售时间";
                continue;
            }

            $insert[] = [
                'name'           => mb_substr($name, 0, 100),
                'category_id'    => (int) $catMap[$catName],
                'creator'        => mb_substr($creator, 0, 100),
                'image'          => $image,
                'price'          => round((float) $price, 2),
                'original_price' => $marketPrice !== '' ? round((float) $marketPrice, 2) : 0,
                'stock'          => (int) $stock,
                'detail'         => $detail,
                'consign_open'   => in_array($resale, ['是', '1', 'true', 'yes'], true) ? 1 : 0,
                'start_time'     => $saleTs ?: null,
                'end_time'       => $saleEndTs ?: null,
                'sale_status'    => 'not_started',
                'status'         => 'normal',
                'weigh'          => 0,
                'createtime'     => $now,
                'updatetime'     => $now,
            ];
        }

        if ($insert) {
            Db::startTrans();
            try {
                foreach (array_chunk($insert, 200) as $chunk) {
                    Db::name('nft_collection')->insertAll($chunk);
                }
                Db::commit();
                $ok = count($insert);
            } catch (Throwable $e) {
                Db::rollback();
                $this->error('导入失败：' . $e->getMessage());
            }
        }
        OperLog::record('藏品管理', '批量导入', '', '成功 ' . $ok . ' 条，失败 ' . count($errors) . ' 条');
        $this->success('导入完成', ['success' => $ok, 'fail' => count($errors), 'errors' => array_slice($errors, 0, 50)]);
    }
}
