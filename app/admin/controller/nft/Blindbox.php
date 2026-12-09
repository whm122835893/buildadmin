<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Blindbox as BlindboxModel;
use app\admin\model\nft\StockLog;
use app\admin\model\nft\OperLog;

/**
 * 盲盒管理（对齐 houtai blindbox 标准：按份销售，开启后按概率随机产出藏品）
 *
 * 核心规则（对齐 houtai bb-save 校验链）：
 * - 概率 0.0001~100（4 位小数），总和必须等于 100%，超出/不足均拦截
 * - 奖池投放量 ≤ 藏品库存池剩余（发行量 - 已售 - 空投 - 其他盲盒占用）
 * - 开盒时校验奖品库存，不足自动降级为空盒并记录异常
 * - 编辑按「藏品+概率」匹配旧奖池条目，保留已开出数 sent
 *
 * 库存模型：奖池配置即账面占用（不实际扣库存），开盒开出时才真实扣库存
 * 并挂库存流水（类型 9=盲盒开出）；空盒为账面降级，无库存动作。
 */
class Blindbox extends Base
{
    protected object $model;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new BlindboxModel();
    }

    /**
     * 分页列表（含奖池快照与剩余可投）
     */
    public function index(): void
    {
        $status = $this->request->get('status/d', -1);
        $keyword = trim((string) $this->request->get('keyword', ''));
        $limit  = $this->request->get('limit/d', 10);
        $page   = $this->request->get('page/d', 1);

        $where = [['is_deleted', '=', 0]];
        if ($status >= 0) {
            $where[] = ['status', '=', $status];
        }
        if ($keyword !== '') {
            $where[] = ['name', 'like', '%' . $keyword . '%'];
        }

        $total = $this->model->where($where)->count();
        $list = $this->model->where($where)
            ->order('id', 'desc')->page($page, $limit)->select()->toArray();

        $collectionNames = Db::name('nft_collection')->column('name', 'id');
        $boxIds = array_column($list, 'id');
        $prizes = $boxIds ? Db::name('nft_blindbox_prize')
            ->where('box_id', 'in', $boxIds)
            ->where('status', 1)
            ->order('id', 'asc')->select()->toArray() : [];

        foreach ($list as &$row) {
            $row['prizes'] = [];
            $row['prize_pool'] = [];
            foreach ($prizes as $p) {
                if ((int) $p['box_id'] === (int) $row['id']) {
                    $p['collection_name'] = $collectionNames[(int) $p['collection_id']] ?? '藏品#' . $p['collection_id'];
                    $row['prizes'][] = $p;
                    $row['prize_pool'][] = $p['name'] . ' ' . $p['probability'] . '%';
                }
            }
            $row['pool_configured'] = count($row['prizes']) > 0;
            $row['left_total'] = array_sum(array_map(fn ($p) => (int) $p['quantity'] - (int) $p['sent'], $row['prizes']));
        }
        unset($row);

        $this->success('', ['list' => $list, 'total' => $total]);
    }

    /**
     * 添加/编辑盲盒（houtai bb-save 校验链）
     */
    public function save(): void
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }
        $id   = $this->request->param('id/d', 0);
        $data = $this->request->post();

        $name = trim(htmlspecialchars_decode((string) ($data['name'] ?? ''), ENT_QUOTES));
        if ($name === '') {
            $this->error('请输入盲盒名称');
        }
        $price = (float) ($data['price'] ?? 0);
        if ($price <= 0) {
            $this->error('请输入有效售价（元）');
        }
        $totalSupply = (int) ($data['total_supply'] ?? 0);
        if ($totalSupply < 1) {
            $this->error('请输入发行总量（≥1）');
        }
        $limitPerUser = max(1, (int) ($data['limit_per_user'] ?? 1));
        $description  = trim(htmlspecialchars_decode((string) ($data['description'] ?? ''), ENT_QUOTES));
        $ruleText     = trim(htmlspecialchars_decode((string) ($data['rule_text'] ?? ''), ENT_QUOTES));

        $prizes = is_array($data['prizes'] ?? null) ? $data['prizes'] : [];
        if (!$prizes) {
            $this->error('请至少配置一个奖品');
        }
        // 1) 单条校验：概率 0.0001~100（万分比整数运算，规避浮点误差）
        $sumW = 0;
        $need = [];
        foreach ($prizes as $p) {
            $cid = (int) ($p['collection_id'] ?? 0);
            $prob = (float) ($p['probability'] ?? 0);
            $qty  = (int) ($p['quantity'] ?? 0);
            if ($cid <= 0) {
                $this->error('奖池中有行未选择藏品');
            }
            if ($prob < 0.0001 || $prob > 100) {
                $this->error('概率需在 0.0001 ~ 100（4 位小数）');
            }
            if ($qty < 1) {
                $this->error('投放数量不能小于 1');
            }
            $sumW += (int) round($prob * 10000);
            $need[$cid] = ($need[$cid] ?? 0) + $qty;
        }
        // 2) 概率总和必须精确等于 100%（10000万分比 × 100）
        if ($sumW > 1000000) {
            $this->error(sprintf('概率总和 %.4f%% 超过 100%%，拦截保存', $sumW / 10000));
        }
        if ($sumW < 1000000) {
            $this->error(sprintf('概率总和 %.4f%% 不足 100%%，请补充奖池或加满概率', $sumW / 10000));
        }

        // 3) 编辑时：发行总量不得低于已售
        if ($id > 0) {
            $old = $this->model->where('id', $id)->where('is_deleted', 0)->find();
            if (!$old) {
                $this->error('盲盒不存在');
            }
            if ($totalSupply < (int) $old->sold_count) {
                $this->error('发行总量不能低于已售数量（' . (int) $old->sold_count . '）');
            }
        }

        // 4) 库存池校验：各藏品投放量 ≤ 库存池剩余（扣除其他盲盒未开出占用）
        foreach ($need as $cid => $qty) {
            $col = Db::name('nft_collection')->where('id', $cid)->find();
            if (!$col) {
                $this->error('奖池藏品不存在（#' . $cid . '）');
            }
            $occupied = BlindboxModel::occupyOf($cid, $id);
            $available = (int) $col['stock'] - $occupied;
            if ($qty > $available) {
                $this->error(sprintf('库存池不足：%s 可投放 %d 份（库存 %d - 其他盲盒占用 %d），本盒需 %d 份', $col['name'], max(0, $available), (int) $col['stock'], $occupied, $qty));
            }
        }

        // 5) 编辑按「藏品+概率」匹配旧条目保留已开出数
        $oldSents = [];
        if ($id > 0) {
            $oldPrizes = Db::name('nft_blindbox_prize')->where('box_id', $id)->select()->toArray();
            foreach ($oldPrizes as $op) {
                foreach ($prizes as $p) {
                    if ((int) $p['collection_id'] === (int) $op['collection_id']
                        && abs((float) $p['probability'] - (float) $op['probability']) < 0.00005) {
                        $oldSents[] = ['cid' => (int) $p['collection_id'], 'prob' => (float) $p['probability'], 'sent' => (int) $op['sent']];
                    }
                }
            }
        }

        $save = [
            'name'           => $name,
            'description'    => $description,
            'price'          => round($price, 2),
            'total_supply'   => $totalSupply,
            'limit_per_user' => $limitPerUser,
            'rule_text'      => $ruleText,
            'admin_id'       => $this->auth->id ?? 0,
            'updatetime'     => time(),
        ];

        Db::startTrans();
        try {
            if ($id > 0) {
                $old->save($save);
                $boxId = $id;
                // 数量校验：新投放量不得低于该条目已开出数
                foreach ($oldSents as $os) {
                    foreach ($prizes as $p) {
                        if ((int) $p['collection_id'] === $os['cid'] && abs((float) $p['probability'] - $os['prob']) < 0.00005
                            && (int) $p['quantity'] < $os['sent']) {
                            Db::rollback();
                            $this->error('投放数量不能低于已开出数（' . $os['sent'] . '）');
                        }
                    }
                }
                Db::name('nft_blindbox_prize')->where('box_id', $boxId)->delete();
            } else {
                $this->model->save(array_merge($save, [
                    'sold_count' => 0,
                    'status'     => 0,
                    'is_deleted' => 0,
                ]));
                $boxId = (int) $this->model->id;
            }
            $now = time();
            foreach ($prizes as $p) {
                $cid = (int) $p['collection_id'];
                $prob = (float) $p['probability'];
                $sent = 0;
                foreach ($oldSents as $os) {
                    if ($os['cid'] === $cid && abs($prob - $os['prob']) < 0.00005) {
                        $sent = $os['sent'];
                        break;
                    }
                }
                Db::name('nft_blindbox_prize')->insert([
                    'box_id'        => $boxId,
                    'collection_id' => $cid,
                    'name'          => Db::name('nft_collection')->where('id', $cid)->value('name') ?: ('藏品#' . $cid),
                    'probability'   => $prob,
                    'quantity'      => (int) $p['quantity'],
                    'sent'          => $sent,
                    'status'        => 1,
                    'createtime'    => $now,
                    'updatetime'    => $now,
                ]);
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('保存失败：' . $e->getMessage());
        }

        OperLog::record('盲盒管理', $id ? '配置' : '创建', '盲盒#' . $boxId,
            $name . ' · 奖池 ' . count($prizes) . ' 项 · 概率合计 100%');
        $this->success($id ? '盲盒配置已保存' : '盲盒已创建（默认停售，请配置后上架）', ['id' => $boxId]);
    }

    /**
     * 上架/停售（上架前置校验：奖池已配置）
     */
    public function toggle(): void
    {
        $id     = $this->request->param('id/d', 0);
        $status = $this->request->param('status/d', 0) ? 1 : 0;
        $row = $this->model->where('id', $id)->where('is_deleted', 0)->find();
        if (!$row) {
            $this->error('盲盒不存在');
        }
        if ($status === 1) {
            $prizeCount = Db::name('nft_blindbox_prize')->where('box_id', $id)->where('status', 1)->count();
            if ($prizeCount === 0) {
                $this->error('奖池未配置，不能上架');
            }
            if ((int) $row->remaining < 1) {
                $this->error('剩余可投为 0，不能上架');
            }
        }
        $row->save(['status' => $status]);
        OperLog::record('盲盒管理', $status ? '上架' : '停售', '盲盒#' . $id, $row->name);
        $this->success($status ? '盲盒已上架，C 端即时开售' : '已停售，C 端立即下架');
    }

    /**
     * 删除（软删；已售过的盒仅可停售后删除，记录保留可追溯）
     */
    public function del(): void
    {
        $ids = $this->request->param('ids/a', []);
        if (!$ids) {
            $this->error('请选择要删除的盲盒');
        }
        $rows = $this->model->where('id', 'in', $ids)->where('is_deleted', 0)->select();
        $sold = 0;
        foreach ($rows as $row) {
            if ((int) $row->status === 1) {
                $this->error('「' . $row->name . '」仍在售，请先停售');
            }
            $sold += (int) $row->sold_count;
        }
        $count = $this->model->where('id', 'in', $ids)->update(['is_deleted' => 1, 'updatetime' => time()]);
        OperLog::record('盲盒管理', '删除', '盲盒#' . implode(',', $ids), '共删除 ' . $count . ' 个' . ($sold ? '（累计已售 ' . $sold . '）' : ''));
        $this->success();
    }

    /**
     * 开盒记录（按盒筛选 + 用户昵称）
     */
    public function records(): void
    {
        $boxId  = $this->request->get('box_id/d', 0);
        $userId = $this->request->get('user_id/d', 0);
        $keyword = trim((string) $this->request->get('keyword', ''));
        $limit  = $this->request->get('limit/d', 10);
        $page   = $this->request->get('page/d', 1);

        $query = Db::name('nft_blindbox_record')->alias('r')
            ->join('user u', 'u.id = r.user_id', 'LEFT')
            ->join('nft_blindbox b', 'b.id = r.box_id', 'LEFT')
            ->field(['r.*', 'u.nickname AS user_name', 'b.name AS box_name']);
        if ($boxId > 0) {
            $query->where('r.box_id', $boxId);
        }
        if ($userId > 0) {
            $query->where('r.user_id', $userId);
        }
        if ($keyword !== '') {
            $query->where('u.nickname', 'like', '%' . $keyword . '%');
        }
        $total = (clone $query)->count();
        $list = $query->order('r.id', 'desc')->page($page, $limit)->select()->toArray();
        $this->success('', ['list' => $list, 'total' => $total]);
    }

    /**
     * 代开盒（购买 1 份并立即开盒——C 端购买成功后的开盒核心逻辑，同一入口）
     *
     * 事务闭环：在售/可投/限购校验 → sold_count+1 → 按概率加权抽取 →
     * 开出（原子扣藏品库存+发持仓+链上记录+库存流水）/ 空盒降级 → 开盒记录落库
     */
    public function open(): void
    {
        $boxId  = $this->request->param('box_id/d', 0);
        $userId = $this->request->param('user_id/d', 0);
        if ($userId <= 0) {
            $this->error('请选择开盒用户');
        }
        $user = Db::name('user')->where('id', $userId)->find();
        if (!$user) {
            $this->error('用户不存在');
        }
        $box = $this->model->where('id', $boxId)->where('is_deleted', 0)->find();
        if (!$box) {
            $this->error('盲盒不存在');
        }
        if ((int) $box->status !== 1) {
            $this->error('盲盒未上架，无法开盒');
        }
        // 空投资格开盒：优先消费该用户未使用的开盒资格（资格发放时已占 airdropped 账，不占 sold_count）
        $useAirdrop = (int) $this->request->param('use_airdrop/d', 0) === 1;
        $eligLogId = 0;
        if ($useAirdrop) {
            $eligLogId = (int) Db::name('nft_airdrop_log')->where('blindbox_id', $boxId)
                ->where('status', 'success')->where('user_id', $userId)
                ->order('id', 'asc')->value('id');
        }
        $remaining = (int) $box->remaining;
        if ($eligLogId <= 0 && $remaining < 1) {
            $this->error('剩余可投为 0（发行 ' . (int) $box->total_supply . ' - 已售 ' . (int) $box->sold_count . ' - 已空投 ' . (int) $box->airdropped . '）');
        }
        $opened = Db::name('nft_blindbox_record')->where('box_id', $boxId)->where('user_id', $userId)->count();
        if ($opened + 1 > (int) $box->limit_per_user) {
            $this->error('已达每人限购上限（' . (int) $box->limit_per_user . ' 份，该用户已开 ' . $opened . ' 份）');
        }

        Db::startTrans();
        try {
            // 1) 计数：有资格走资格开盒（不占 sold_count）；否则售卖计数原子递增（防并发超发）
            if ($eligLogId > 0) {
                Db::name('nft_airdrop_log')->where('id', $eligLogId)->update(['status' => 'used']);
            } else {
                $affected = Db::name('nft_blindbox')
                    ->where('id', $boxId)
                    ->whereRaw('total_supply - sold_count - airdropped >= 1')
                    ->inc('sold_count')->update();
                if (!$affected) {
                    Db::rollback();
                    $this->error('剩余可投不足，开盒失败');
                }
            }

            // 2) 概率加权抽取（万分比整数运算；仅在启用且有剩余份额的条目中抽取）
            $prizes = Db::name('nft_blindbox_prize')->where('box_id', $boxId)
                ->where('status', 1)->whereColumn('sent', '<', 'quantity')
                ->order('id', 'asc')->select()->toArray();
            [$prize, $degraded] = $this->drawPrize($boxId, $prizes);

            $record = [
                'box_id'       => $boxId,
                'user_id'      => $userId,
                'order_id'     => 0,
                'prize_id'     => 0,
                'collection_id' => 0,
                'prize_name'   => '空盒（库存降级）',
                'hold_id'      => 0,
                'is_degraded'  => 0,
                'createtime'   => time(),
            ];

            if ($prize) {
                // 3) 奖品条目原子占用（防并发超发）
                $taken = Db::name('nft_blindbox_prize')
                    ->where('id', $prize['id'])->whereColumn('sent', '<', 'quantity')
                    ->inc('sent')->update();
                if ($taken) {
                    $col = Db::name('nft_collection')->where('id', $prize['collection_id'])->find();
                    // 4) 藏品库存原子扣减；不足自动降级空盒（对齐 houtai 降级规则）
                    $stockOk = $col && Db::name('nft_collection')
                        ->where('id', $prize['collection_id'])->where('stock', '>=', 1)
                        ->dec('stock', 1)->update();
                    if ($stockOk) {
                        $prizeId = $prize['id'];
                        // 发放持仓 + 链上记录 + 库存流水（真实扣减）
                        $tokenId = '0x' . bin2hex(random_bytes(16));
                        $holdId = Db::name('nft_user_collection')->insertGetId([
                            'user_id'       => $userId,
                            'collection_id' => $prize['collection_id'],
                            'series_id'     => (int) ($col['series_id'] ?: 0),
                            'token_id'      => $tokenId,
                            'chain_address' => $col['chain_address'] ?? '',
                            'source'        => 'blindbox',
                            'quantity'      => 1,
                            'status'        => 'normal',
                            'createtime'    => time(),
                            'updatetime'    => time(),
                        ]);
                        Db::name('nft_chain_log')->insert([
                            'type'             => 'transfer',
                            'collection_id'    => $prize['collection_id'],
                            'user_id'          => $userId,
                            'token_id'         => $tokenId,
                            'contract_address' => $col['chain_address'] ?? '',
                            'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                            'block_number'     => random_int(1000000, 9999999),
                            'status'           => 'success',
                            'chain_response'   => json_encode(['hold_id' => $holdId, 'box_id' => $boxId, 'blindbox' => true], JSON_UNESCAPED_UNICODE),
                            'remark'           => '盲盒开出：「' . $box->name . '」开出「' . $prize['name'] . '」',
                            'createtime'       => time(),
                            'updatetime'       => time(),
                        ]);
                        StockLog::record((int) $prize['collection_id'], 9, -1, '盲盒开出：' . $box->name, (int) ($this->auth->id ?? 0));

                        $record['prize_id']     = $prizeId;
                        $record['collection_id'] = (int) $prize['collection_id'];
                        $record['prize_name']   = $prize['name'];
                        $record['hold_id']      = $holdId;
                    } else {
                        // 库存不足：回退奖品占用，降级空盒
                        Db::name('nft_blindbox_prize')->where('id', $prize['id'])->dec('sent', 1)->update();
                        $record['is_degraded'] = 1;
                        $record['prize_name']  = '空盒（库存降级：' . ($col['name'] ?? '藏品') . '库存不足）';
                    }
                } else {
                    $record['prize_name'] = '空盒（奖品份额已被占用）';
                }
            } else {
                $record['prize_name'] = '空盒（无可用奖品条目）';
            }

            $recordId = Db::name('nft_blindbox_record')->insertGetId($record);
            // 资格消费留痕（对账：used 明细可追溯到开盒记录）
            if ($eligLogId > 0) {
                Db::name('nft_airdrop_log')->where('id', $eligLogId)
                    ->update(['remark' => '已开盒，开盒记录#' . $recordId]);
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('开盒失败：' . $e->getMessage());
        }

        OperLog::record('盲盒管理', '代开盒', '盲盒#' . $boxId,
            $box->name . ' · 用户#' . $userId . ($eligLogId > 0 ? ' · 空投资格开盒' : '') . ' · 开出「' . $record['prize_name'] . '」');
        $this->success($eligLogId > 0 ? '开盒完成（已使用空投资格）' : '开盒完成', [
            'record_id'  => $recordId,
            'prize_name' => $record['prize_name'],
            'is_degraded'=> (int) $record['is_degraded'],
            'collection_id' => (int) $record['collection_id'],
            'hold_id'    => (int) $record['hold_id'],
            'remaining'  => max(0, $remaining - 1),
        ]);
    }

    /**
     * 概率加权抽取（万分比整数运算）
     *
     * @return array [prize|null, degraded]
     */
    protected function drawPrize(int $boxId, array $prizes): array
    {
        if (!$prizes) {
            return [null, false];
        }
        $weights = [];
        $totalW = 0;
        foreach ($prizes as $p) {
            $w = (int) round((float) $p['probability'] * 10000);
            if ($w <= 0) {
                continue;
            }
            $weights[] = ['prize' => $p, 'weight' => $w];
            $totalW += $w;
        }
        if ($totalW <= 0) {
            return [null, false];
        }
        $rand = mt_rand(1, $totalW);
        $acc = 0;
        foreach ($weights as $item) {
            $acc += $item['weight'];
            if ($rand <= $acc) {
                return [$item['prize'], false];
            }
        }
        return [$weights[count($weights) - 1]['prize'], false];
    }
}
