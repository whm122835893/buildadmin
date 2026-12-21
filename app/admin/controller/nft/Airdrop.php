<?php

namespace app\admin\controller\nft;

use Throwable;
use think\exception\HttpResponseException;
use think\facade\Db;
use app\admin\model\nft\Airdrop as AirdropModel;
use app\admin\model\nft\OperLog;
use app\common\controller\Backend;

/**
 * 空投活动
 *
 * 发放闭环（参照 houtai 标准）：
 * - 发放名录预览 preview：执行前圈人统计 + 逐人明细，可核对后发放
 * - 定时发放 plan_time：到点自动执行（进入列表页时懒触发，亦可外部 cron 调 index 接口）
 * - 到账方式 claim_mode：0=直接到账 / 1=需用户领取（发放后持仓待领取，管理员确认到账）
 * - 批次撤销 revoke：回收后再次执行即自动补发差额（已撤销用户重新进入圈人范围）
 */
class Airdrop extends Base
{
    /**
     * @var object
     * @phpstan-var AirdropModel
     */
    protected bool $softDelete = true;

    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'title';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['collection', 'blindbox'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new AirdropModel();
    }

    /**
     * 列表：进入页面时先懒执行到期定时任务
     */
    public function index(): void
    {
        $this->runScheduled();
        try {
            parent::index();
        } catch (HttpResponseException $e) {
            // 规则 14 列表展示：rule_value（转义 JSON）替换为人读摘要（藏品名 · 尾号 · 模式）
            $resp = $e->getResponse();
            $data = $resp->getData();
            if (is_array($data) && ($data['code'] ?? 0) == 1 && !empty($data['data']['list'])) {
                foreach ($data['data']['list'] as &$row) {
                    if ((int) ($row['rule_type'] ?? 0) === 14) {
                        $conf  = $this->decodeJsonRule((string) $row['rule_value']) ?: [];
                        $cname = Db::name('nft_collection')->where('id', (int) ($conf['col'] ?? 0))->value('name') ?: ('藏品#' . ($conf['col'] ?? 0));
                        $tailT = isset($conf['tail']) && (int) $conf['tail'] >= 0 ? '尾号 ' . (int) $conf['tail'] : '尾号不限';
                        $modeT = (int) ($conf['mode'] ?? 1) === 2 ? '1:1 按尾号持仓' : '每人 1 份';
                        $row['rule_value'] = $cname . ' · ' . $tailT . ' · ' . $modeT;
                    }
                }
                unset($row);
                throw new HttpResponseException(\think\Response::create($data, 'json'));
            }
            throw $e;
        }
    }

    /**
     * 新增/编辑：时间字段归一化（前端 datetime 字符串 → 时间戳，int 字段直接落库会被截断）
     */
    public function add(): void
    {
        if ($this->request->isPost()) {
            $this->withPostRaw($this->normalizeRule14($this->normalizeTimes($this->request->post())));
        }
        parent::add();
    }

    public function edit(): void
    {
        if ($this->request->isPost()) {
            $this->withPostRaw($this->normalizeRule14($this->normalizeTimes($this->request->post())));
        }
        parent::edit();
    }

    /**
     * datetime 字符串 → 时间戳（兼容时间戳直传）
     */
    private function normalizeTimes(array $data): array
    {
        foreach (['start_time', 'end_time', 'plan_time'] as $field) {
            if (isset($data[$field]) && $data[$field] !== null && $data[$field] !== '' && !is_numeric($data[$field])) {
                $ts = strtotime((string) $data[$field]);
                if ($ts === false) {
                    $this->error('时间格式错误：' . $field);
                }
                $data[$field] = $ts;
            }
        }
        return $data;
    }

    /**
     * 规则 14（按持仓编号尾号）参数校验 + 归一化：
     * 校验凭证藏品/尾号/模式，命中份数与空投总量比对，入库统一为干净 JSON
     */
    private function normalizeRule14(array $data): array
    {
        if ((int) ($data['rule_type'] ?? 0) != 14) {
            return $data;
        }
        $conf = $this->decodeJsonRule((string) ($data['rule_value'] ?? ''));
        if (!is_array($conf)) {
            $this->error('规则参数格式错误（按持仓编号尾号）');
        }
        $col  = (int) ($conf['col'] ?? 0);
        $tail = (int) ($conf['tail'] ?? -1);
        $mode = (int) ($conf['mode'] ?? 1);
        if ($col <= 0 || !Db::name('nft_collection')->where('id', $col)->count()) {
            $this->error('请选择凭证藏品');
        }
        if ($tail < -1 || $tail > 9) {
            $this->error('编号尾号取值 0~9（-1 = 不限）');
        }
        if (!in_array($mode, [1, 2])) {
            $this->error('发放模式错误');
        }
        $data['rule_value'] = json_encode($conf, JSON_UNESCAPED_UNICODE);

        $holds = Db::name('nft_user_collection')
            ->where('collection_id', $col)
            ->where('status', 'normal')
            ->when($tail >= 0, fn ($q) => $q->whereLike('token_id', '%' . $tail))
            ->column('user_id');
        $need = $mode == 2 ? count($holds) : (count($holds) ? count(array_unique($holds)) : 0);
        if ($need <= 0) {
            $this->error($tail >= 0 ? '该藏品没有编号尾数为 ' . $tail . ' 的有效持仓，无需发放' : '该藏品当前无有效持仓，无需发放');
        }
        if ((int) ($data['total_count'] ?? 0) < $need) {
            $modeTxt = $mode == 2 ? '份尾号持仓' : '名命中用户';
            $this->error('当前规则命中 ' . $need . ' ' . $modeTxt . '，空投总量请 ≥ ' . $need);
        }
        return $data;
    }

    /**
     * 规则 JSON 解码：反转义到稳定后解析
     */
    private function decodeJsonRule(string $value): ?array
    {
        $decoded = trim(html_entity_decode($value, ENT_QUOTES, 'UTF-8'));
        $conf    = json_decode($decoded, true);
        if (!is_array($conf)) {
            $conf = json_decode($value, true);
        }
        return is_array($conf) ? $conf : null;
    }

    /**
     * 圈人查询构造（execute / preview 共用）
     */
    /**
     * 12 种定向规则字典（对齐 houtai AIR_RULES；0=旧版 condition_type 口径）
     */
    public const RULE_TYPES = [
        1  => '指定用户',
        2  => '全部用户',
        3  => '按邀请数',
        4  => '持有藏品',
        5  => '持仓门槛',
        6  => '白名单',
        7  => '按消费',
        8  => '老用户',
        9  => '随机抽样',
        10 => '按标签',
        11 => '邀请排行',
        13 => '按名单',
        14 => '按持仓编号尾号',
    ];

    private function buildTargetQuery(object $row): \think\db\Query
    {
        $ruleType = (int) ($row->rule_type ?? 0);
        if ($ruleType > 0) {
            return $this->buildRuleQuery($row, $ruleType, (string) $row->rule_value);
        }

        // 旧版 condition_type 口径（兼容存量任务）
        $query = Db::name('user')->where('status', 'enable');
        if ($row->condition_type == 'new_user') {
            $query->where('join_time', '>', time() - 7 * 86400);
        } elseif ($row->condition_type == 'vip') {
            $query->where('group_id', '>', 1);
        } elseif ($row->condition_type == 'specified') {
            $query->where('id', 'in', $row->condition_value ?: '0');
        }
        return $query;
    }

    /**
     * 按规则类型构建圈人查询（执行时按条件实时圈人）
     */
    private function buildRuleQuery(object $row, int $ruleType, string $value): \think\db\Query
    {
        $query = Db::name('user')->where('status', 'enable');
        switch ($ruleType) {
            case 1: // 指定用户：逗号分隔用户 ID
                $ids = array_filter(array_map('intval', explode(',', $value)));
                $ids ? $query->whereIn('id', $ids) : $query->whereRaw('1=0');
                break;
            case 2: // 全部用户
                break;
            case 3: // 按邀请数：邀请 ≥ N 人
                $th = max(1, (int) $value);
                $counts = Db::name('nft_invite_log')->where('status', 'normal')
                    ->field('user_id, COUNT(*) AS c')->group('user_id')->select()->toArray();
                $ids = array_map(fn($r) => (int) $r['user_id'], array_values(array_filter($counts, fn($r) => (int) $r['c'] >= $th)));
                $ids ? $query->whereIn('id', $ids) : $query->whereRaw('1=0');
                break;
            case 4: // 持有指定藏品（凭证空投：持有 N 份投 N 份，份数在圈人结果外单独计算）
                $colId = (int) $value;
                $ids = Db::name('nft_user_collection')->where('collection_id', $colId)->where('status', 'normal')->column('user_id');
                $ids ? $query->whereIn('id', array_unique($ids)) : $query->whereRaw('1=0');
                break;
            case 5: // 持仓门槛：持仓总数 ≥ N 份
                $th = max(1, (int) $value);
                $counts = Db::name('nft_user_collection')->where('status', 'normal')
                    ->field('user_id, COUNT(*) AS c')->group('user_id')->select()->toArray();
                $ids = array_map(fn($r) => (int) $r['user_id'], array_values(array_filter($counts, fn($r) => (int) $r['c'] >= $th)));
                $ids ? $query->whereIn('id', $ids) : $query->whereRaw('1=0');
                break;
            case 6: // 白名单：用户 ID / 手机号列表
                $query->where('id', 'in', $this->parseUserRefs($value) ?: [0]);
                break;
            case 7: // 按消费：累计实付 ≥ N 元
                $th = floatval($value);
                $sums = Db::name('nft_order')->where('pay_status', 'paid')->whereIn('status', ['paid', 'completed'])
                    ->field('user_id, SUM(pay_price) AS s')->group('user_id')->select()->toArray();
                $ids = array_map(fn($r) => (int) $r['user_id'], array_values(array_filter($sums, fn($r) => (float) $r['s'] >= $th)));
                $ids ? $query->whereIn('id', $ids) : $query->whereRaw('1=0');
                break;
            case 8: // 老用户：注册早于指定日期
                $ts = strtotime($value);
                $ts ? $query->where('create_time', '<', $ts) : $query->whereRaw('1=0');
                break;
            case 9: // 随机抽样：全体用户随机抽 N 人
                $n = max(1, (int) $value);
                $ids = Db::name('user')->where('status', 'enable')->orderRaw('RAND()')->limit($n)->column('id');
                $ids ? $query->whereIn('id', $ids) : $query->whereRaw('1=0');
                break;
            case 10: // 按标签：用户标签含指定关键字
                $tag = trim($value);
                $tag !== '' ? $query->whereLike('tags', '%' . $tag . '%') : $query->whereRaw('1=0');
                break;
            case 11: // 邀请排行：邀请数 Top N
                $n = max(1, (int) $value);
                $counts = Db::name('nft_invite_log')->where('status', 'normal')
                    ->field('user_id, COUNT(*) AS c')->group('user_id')->select()->toArray();
                usort($counts, fn($a, $b) => (int) $b['c'] - (int) $a['c']);
                $ids = array_map(fn($r) => (int) $r['user_id'], array_slice($counts, 0, $n));
                $ids ? $query->whereIn('id', $ids) : $query->whereRaw('1=0');
                break;
            case 14: // 按持仓编号尾号：尾号筛选有效持仓（token_id 末位匹配，mode 由 ruleQuantities 控制份数展开）
                $conf14 = $this->decodeJsonRule($value) ?: [];
                $col14  = (int) ($conf14['col'] ?? 0);
                $tail14 = (int) ($conf14['tail'] ?? -1);
                $holds = Db::name('nft_user_collection')
                    ->where('collection_id', $col14)
                    ->where('status', 'normal')
                    ->when($tail14 >= 0, fn ($q) => $q->whereLike('token_id', '%' . $tail14))
                    ->column('user_id');
                $ids = array_values(array_unique(array_map('intval', $holds)));
                $ids ? $query->whereIn('id', $ids) : $query->whereRaw('1=0');
                break;
            case 13: // 按名单：名单管理快照
                $roster = Db::name('nft_roster')->where('id', (int) $value)->find();
                if (!$roster) {
                    throw new \RuntimeException('引用的名单不存在或已删除');
                }
                $ids = array_filter(array_map('intval', explode(',', (string) $roster['user_ids'])));
                $ids ? $query->whereIn('id', $ids) : $query->whereRaw('1=0');
                break;
            default:
                $query->whereRaw('1=0');
        }
        return $query;
    }

    /**
     * 解析用户引用（用户 ID / 手机号混排）→ 用户 ID 数组
     */
    private function parseUserRefs(string $value): array
    {
        $lines = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,，;；]+/u', $value)))));
        if (!$lines) {
            return [];
        }
        $ids  = array_map('intval', Db::name('user')->whereIn('id', $lines)->where('status', 'enable')->column('id'));
        $rest = array_diff($lines, array_map('strval', $ids));
        if ($rest) {
            $ids = array_merge($ids, array_map('intval', Db::name('user')->whereIn('mobile', $rest)->where('status', 'enable')->column('id')));
        }
        return array_values(array_unique($ids));
    }

    /**
     * 规则类型 4（持有藏品）的份数映射：持有 N 份投 N 份
     */
    private function ruleQuantities(object $row): array
    {
        $ruleType = (int) ($row->rule_type ?? 0);
        if ($ruleType === 4) {
            $holds = Db::name('nft_user_collection')
                ->where('collection_id', (int) $row->rule_value)
                ->where('status', 'normal')
                ->field('user_id, COUNT(*) AS c')->group('user_id')->select()->toArray();
            $map = [];
            foreach ($holds as $h) {
                $map[(int) $h['user_id']] = (int) $h['c'];
            }
            return $map;
        }
        if ($ruleType === 14) {
            // 按持仓编号尾号：mode 1 每人 1 份（返回空=按 1 份计）；mode 2 按尾号持仓 1:1 展开
            $conf = $this->decodeJsonRule((string) $row->rule_value) ?: [];
            if ((int) ($conf['mode'] ?? 1) !== 2) {
                return [];
            }
            $col  = (int) ($conf['col'] ?? 0);
            $tail = (int) ($conf['tail'] ?? -1);
            $holds = Db::name('nft_user_collection')
                ->where('collection_id', $col)
                ->where('status', 'normal')
                ->when($tail >= 0, fn ($q) => $q->whereLike('token_id', '%' . $tail))
                ->field('user_id, COUNT(*) AS c')->group('user_id')->select()->toArray();
            $map = [];
            foreach ($holds as $h) {
                $map[(int) $h['user_id']] = (int) $h['c'];
            }
            return $map;
        }
        return [];
    }

    /**
     * 发放名录预览：圈人统计 + 前 50 条明细（执行前核对）
     */
    public function preview(): void
    {
        $id  = $this->request->post('id/d', 0);
        $row = $this->model->find($id);
        if (!$row) {
            $this->error(__('Record not found'));
        }
        $isBox = (int) $row->target_type === 2;
        $remain = 0;
        if ($isBox) {
            $box = Db::name('nft_blindbox')->where('id', $row->blindbox_id)->where('is_deleted', 0)->find();
            if (!$box) {
                $this->error('盲盒不存在或已删除');
            }
            // 剩余可投 = 发行量 − 已售 − 已空投（盲盒独立账，不吃藏品库存池）
            $boxRemain = max(0, (int)$box['total_supply'] - (int)$box['sold_count'] - (int)$box['airdropped']);
            $remain = min((int)$row->total_count - ((int)$row->sent_count - (int)$row->revoke_num), $boxRemain);
            if ($remain <= 0) {
                $this->error($boxRemain <= 0 ? '盲盒剩余可投不足（发行 ' . (int)$box['total_supply'] . ' - 已售 ' . (int)$box['sold_count'] . ' - 已空投 ' . (int)$box['airdropped'] . '）' : '份额已发完，无可发放差额');
            }
        } else {
            $collection = Db::name('nft_collection')->where('id', $row->collection_id)->find();
            if (!$collection) {
                $this->error('藏品不存在');
            }
            $remain = min((int)$row->total_count - ((int)$row->sent_count - (int)$row->revoke_num), (int)$collection['stock']);
            if ($remain <= 0) {
                $this->error((int)$collection['stock'] <= 0 ? '藏品库存不足' : '份额已发完，无可发放差额');
            }
        }

        $query = $this->buildTargetQuery($row);
        // 排除已发放（已撤销的重新进入圈人范围 = 补发差额）
        $sentUserIds = Db::name('nft_airdrop_log')->where('airdrop_id', $row->id)
            ->where('status', 'success')->column('user_id');
        if ($sentUserIds) {
            $query->whereNotIn('id', $sentUserIds);
        }
        // 重复拥有策略预览口径与执行一致（盲盒任务：已拥有未使用资格）
        $ownedUserIds = [];
        if (($row->duplicate_policy ?: 'skip') == 'skip') {
            if ($isBox) {
                // 已拥有资格（含已使用 used——已开过盒的用户在 skip 策略下不再重复发放）
                $ownedUserIds = Db::name('nft_airdrop_log')->where('blindbox_id', $row->blindbox_id)
                    ->where('status', 'in', ['success', 'used'])->column('user_id');
            } else {
                $ownedUserIds = Db::name('nft_user_collection')->where('collection_id', $row->collection_id)
                    ->where('status', 'normal')->column('user_id');
            }
        }
        $skipOwned = 0;
        $refillIds = Db::name('nft_airdrop_log')->where('airdrop_id', $row->id)
            ->where('status', 'revoked')->column('user_id');

        $rows = (clone $query)->field('id,nickname')->limit(200)->select()->toArray();
        // 规则 4（持有藏品）：展示每人持有份数 → 发放份数
        $quantities = $this->ruleQuantities($row);
        $list = [];
        $grantWord = $isBox ? '发放资格' : '发放';
        $skipWord  = $isBox ? '跳过（已拥有该盲盒资格）' : '跳过（已拥有该藏品）';
        $refillWord = $isBox ? '补发资格（此前已撤销）' : '补发（此前已撤销）';
        foreach ($rows as $u) {
            $skip = in_array($u['id'], $ownedUserIds);
            if ($skip) {
                $skipOwned++;
            }
            $own = $quantities[$u['id']] ?? 0;
            $action = $skip ? $skipWord : (in_array($u['id'], $refillIds) ? $refillWord : $grantWord);
            if ($quantities) {
                $action .= ' ' . $own . ' 份（持有 ' . $own . ' 份）';
            }
            $list[] = [
                'id'       => $u['id'],
                'nickname' => $u['nickname'],
                'action'   => $action,
            ];
            if (count($list) >= 50) {
                break;
            }
        }
        $eligible = (clone $query)->whereNotIn('id', $ownedUserIds ?: [0])->count();

        $this->success('', [
            'remain'        => $remain,
            'eligible'      => (int) min($eligible, $remain),
            'units'         => $quantities ? (int) min(array_sum(array_diff_key($quantities, array_flip($sentUserIds))), $remain) : null,
            'skip_owned'    => $skipOwned,
            'refill_total'  => 0,
            'claim_mode'    => (int) $row->claim_mode,
            'list'          => $list,
        ]);
    }

    /**
     * 执行空投（自动排除已发放用户；已撤销用户重新纳入 = 补发差额）
     */
    public function execute(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要执行的活动');
        }
        $rows  = $this->model->where('id', 'in', $ids)->select();
        $total = 0;
        $refill = 0;
        $skipped = [];
        foreach ($rows as $row) {
            try {
                $result = $this->executeOne($row);
            } catch (Throwable $e) {
                $this->error('空投执行失败（' . $row->title . '）：' . $e->getMessage());
            }
            if (isset($result['skip'])) {
                $skipped[] = $row->title . '（' . $result['skip'] . '）';
                continue;
            }
            // 按名单规则：执行后标记名单为「已引用」（被引用后不可删除）
            if ((int) ($row->rule_type ?? 0) === 13 && (int) $row->rule_value > 0) {
                Db::name('nft_roster')->where('id', (int) $row->rule_value)->update(['referenced' => 1]);
            }
            $total  += $result['n'];
            $refill += $result['refill'];
        }
        $msg = '空投执行完成，共发放 ' . $total . ' 份';
        if ($refill > 0) {
            $msg .= '，其中补发 ' . $refill . ' 份';
        }
        if ($skipped) {
            $msg .= '；已跳过：' . implode('、', $skipped);
        }
        OperLog::record('空投管理', '执行发放', '活动#' . implode(',', $ids), $msg);
        $this->success($msg);
    }

    /**
     * 执行单个活动，返回 ['n'=>发放数,'refill'=>补发数] 或 ['skip'=>原因]；异常抛出
     */
    private function executeOne(object $row): array
    {
        // 盲盒任务：发放的是开盒资格（不发持仓，占用盲盒 airdropped 独立账）
        if ((int) $row->target_type === 2) {
            return $this->executeOneBox($row);
        }
        if ($row->status != 'normal') {
            return ['skip' => '已下架'];
        }
        if ($row->start_time && time() < (int)$row->start_time) {
            return ['skip' => '未到开始时间'];
        }
        if ($row->end_time && time() > (int)$row->end_time) {
            return ['skip' => '已结束'];
        }
        $collection = Db::name('nft_collection')->where('id', $row->collection_id)->find();
        if (!$collection) {
            throw new \RuntimeException('藏品不存在');
        }
        $remain = min((int)$row->total_count - ((int)$row->sent_count - (int)$row->revoke_num), (int)$collection['stock']);
        if ($remain <= 0) {
            return ['skip' => ((int)$collection['stock'] <= 0 ? '藏品库存不足' : '份额已发完')];
        }

        $query = $this->buildTargetQuery($row);
        // 排除「仍在账」的已发放用户；已撤销（revoked）的用户重新纳入圈人范围，即补发差额
        $sentUserIds = Db::name('nft_airdrop_log')->where('airdrop_id', $row->id)
            ->where('status', 'success')->column('user_id');
        if ($sentUserIds) {
            $query->whereNotIn('id', $sentUserIds);
        }
        // 重复拥有策略：skip=已拥有该藏品的用户跳过；overlay=允许叠加（跳过检查）
        if (($row->duplicate_policy ?: 'skip') == 'skip') {
            $ownedUserIds = Db::name('nft_user_collection')->where('collection_id', $row->collection_id)
                ->where('status', 'normal')->column('user_id');
            if ($ownedUserIds) {
                $query->whereNotIn('id', $ownedUserIds);
            }
        }
        // 本批待补发用户（此前撤销过），用于结果文案统计
        $revokedUserIds = Db::name('nft_airdrop_log')->where('airdrop_id', $row->id)
            ->where('status', 'revoked')->column('user_id');

        // 规则 4（持有藏品）：持有 N 份投 N 份，须按份数分配总额
        $quantities = $this->ruleQuantities($row);
        $users = $quantities
            ? $query->field('id,nickname')->select()->toArray()
            : $query->limit($remain)->select()->toArray();
        if (!$users) {
            return ['skip' => '无符合条件的待发放用户'];
        }

        // 到账方式：需用户领取时持仓与明细均记「待领取」，确认领取后转「已到账」
        $claimStatus = (int) $row->claim_mode === 1 ? 0 : 1;

        $n = 0;
        $refill = 0;
        Db::startTrans();
        try {
            foreach ($users as $u) {
                // 规则 4：持有 N 份投 N 份（受剩余份额封顶）；其余规则每人 1 份
                $qty = $quantities ? min($quantities[(int) $u['id']] ?? 1, $remain - $n) : 1;
                if ($qty <= 0) {
                    break;
                }
                for ($i = 0; $i < $qty; $i++) {
                    $tokenId = '0x' . bin2hex(random_bytes(16));
                    $ucId = Db::name('nft_user_collection')->insertGetId([
                        'user_id'       => $u['id'],
                        'collection_id' => $row->collection_id,
                        'series_id'     => (int)($collection['series_id'] ?: 0),
                        'token_id'      => $tokenId,
                        'chain_address' => $collection['chain_address'],
                        'source'        => 'airdrop',
                        'source_id'     => $row->id,
                        'quantity'      => 1,
                        'claim_status'  => $claimStatus,
                        'status'        => 'normal',
                        'createtime'    => time(),
                        'updatetime'    => time(),
                    ]);
                    // 空投写入链上铸造发放记录
                    Db::name('nft_chain_log')->insert([
                        'type'             => 'transfer',
                        'collection_id'    => $row->collection_id,
                        'user_id'          => $u['id'],
                        'token_id'         => $tokenId,
                        'contract_address' => $collection['chain_address'],
                        'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                        'block_number'     => random_int(1000000, 9999999),
                        'status'           => 'success',
                        'chain_response'   => json_encode(['user_collection_id' => $ucId, 'airdrop_id' => $row->id], JSON_UNESCAPED_UNICODE),
                        'remark'           => '空投发放，活动：' . $row->title,
                        'createtime'       => time(),
                        'updatetime'       => time(),
                    ]);
                }
                Db::name('nft_airdrop_log')->insert([
                    'airdrop_id'         => $row->id,
                    'user_id'            => $u['id'],
                    'username'           => $u['nickname'],
                    'user_collection_id' => $ucId,
                    'quantity'           => $qty,
                    'status'             => 'success',
                    'claim_status'       => $claimStatus,
                    'createtime'         => time(),
                ]);
                $n += $qty;
                if (in_array($u['id'], $revokedUserIds)) {
                    $refill++;
                }
            }
            // 空投占用发行库存（原子扣减，防止超发）；仅实际发放大于 0 份时执行
            if ($n > 0) {
                $affected = Db::name('nft_collection')
                    ->where('id', $row->collection_id)
                    ->where('stock', '>=', $n)
                    ->dec('stock', $n)
                    ->update();
                if (!$affected) {
                    throw new \think\exception\ValidateException('藏品库存不足，无法发放 ' . $n . ' 份');
                }
                \app\admin\model\nft\StockLog::record((int) $row->collection_id, 5, $n, '空投：' . $row->title);
                $update = ['sent_count' => (int)$row->sent_count + $n];
                if ((int) $row->claim_mode === 1) {
                    $update['claim_pending'] = (int) $row->claim_pending + $n;
                }
                $row->save($update);
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            throw $e;
        }
        return ['n' => $n, 'refill' => $refill];
    }

    /**
     * 执行盲盒资格发放（target_type=2）
     * 发放的是「开盒资格」：写资格明细（airdrop_log.target_type=2），盲盒 airdropped 独立账即时占量；
     * 不动藏品库存、不发持仓、不写链上记录。撤销后可再次执行补发差额。
     */
    private function executeOneBox(object $row): array
    {
        if ($row->status != 'normal') {
            return ['skip' => '已下架'];
        }
        if ($row->start_time && time() < (int)$row->start_time) {
            return ['skip' => '未到开始时间'];
        }
        if ($row->end_time && time() > (int)$row->end_time) {
            return ['skip' => '已结束'];
        }
        $box = Db::name('nft_blindbox')->where('id', $row->blindbox_id)->where('is_deleted', 0)->find();
        if (!$box) {
            throw new \RuntimeException('盲盒不存在');
        }
        $boxRemain = max(0, (int)$box['total_supply'] - (int)$box['sold_count'] - (int)$box['airdropped']);
        $remain = min((int)$row->total_count - ((int)$row->sent_count - (int)$row->revoke_num), $boxRemain);
        if ($remain <= 0) {
            return ['skip' => ($boxRemain <= 0 ? '盲盒剩余可投不足' : '份额已发完')];
        }

        $query = $this->buildTargetQuery($row);
        // 排除本任务「仍在账」的已发放资格；已撤销（revoked）的用户重新纳入 = 补发差额
        $sentUserIds = Db::name('nft_airdrop_log')->where('airdrop_id', $row->id)
            ->where('status', 'success')->column('user_id');
        if ($sentUserIds) {
            $query->whereNotIn('id', $sentUserIds);
        }
        // 重复策略：skip=已拥有该盲盒资格的用户跳过（含已开盒 used——任意任务发放）；overlay=允许叠加
        if (($row->duplicate_policy ?: 'skip') == 'skip') {
            $ownedUserIds = Db::name('nft_airdrop_log')->where('blindbox_id', $row->blindbox_id)
                ->where('status', 'in', ['success', 'used'])->column('user_id');
            if ($ownedUserIds) {
                $query->whereNotIn('id', $ownedUserIds);
            }
        }
        $revokedUserIds = Db::name('nft_airdrop_log')->where('airdrop_id', $row->id)
            ->where('status', 'revoked')->column('user_id');

        $users = $query->limit($remain)->select();
        if ($users->isEmpty()) {
            return ['skip' => '无符合条件的待发放用户'];
        }

        // 需用户领取时资格记「待激活」，确认领取后转「已到账」
        $claimStatus = (int) $row->claim_mode === 1 ? 0 : 1;

        $n = 0;
        $refill = 0;
        Db::startTrans();
        try {
            foreach ($users as $u) {
                Db::name('nft_airdrop_log')->insert([
                    'airdrop_id'         => $row->id,
                    'target_type'        => 2,
                    'blindbox_id'        => (int) $row->blindbox_id,
                    'user_id'            => $u['id'],
                    'username'           => $u['nickname'],
                    'user_collection_id' => 0,
                    'quantity'           => 1,
                    'status'             => 'success',
                    'claim_status'       => $claimStatus,
                    'createtime'         => time(),
                ]);
                $n++;
                if (in_array($u['id'], $revokedUserIds)) {
                    $refill++;
                }
            }
            // 盲盒独立空投账原子占量（防并发超发）
            if ($n > 0) {
                $affected = Db::name('nft_blindbox')
                    ->where('id', $row->blindbox_id)
                    ->whereRaw('total_supply - sold_count - airdropped >= ?', [$n])
                    ->inc('airdropped', $n)->update();
                if (!$affected) {
                    throw new \think\exception\ValidateException('盲盒剩余可投不足，无法发放 ' . $n . ' 份资格');
                }
                $update = ['sent_count' => (int)$row->sent_count + $n];
                if ((int) $row->claim_mode === 1) {
                    $update['claim_pending'] = (int)$row->claim_pending + $n;
                }
                $row->save($update);
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            throw $e;
        }
        return ['n' => $n, 'refill' => $refill];
    }

    /**
     * 撤销批次（回收未寄售、未锁定的空投持仓；参照 houtai 标准）
     * 已寄售/已锁定的部分明确不可回收；回收后库存回补，份额可用于再次发放（补发差额）
     */
    public function revoke(): void
    {
        $id  = $this->request->post('id/d', 0);
        $task = $this->model->find($id);
        if (!$task) {
            $this->error(__('Record not found'));
        }
        if ((int)$task->sent_count <= 0) {
            $this->error('该活动尚未发放过藏品，无需撤销');
        }

        // 盲盒资格任务：回收未使用的开盒资格，盲盒可投量即时回补（已开盒 used 的资格不可回收）
        if ((int)$task->target_type === 2) {
            $logs = Db::name('nft_airdrop_log')->where('airdrop_id', $id)
                ->where('status', 'success')->field('id,user_id')->select()->toArray();
            if (!$logs) {
                $this->error('没有可回收的开盒资格（已开盒的资格不可回收）');
            }
            $count = count($logs);
            Db::startTrans();
            try {
                Db::name('nft_airdrop_log')->where('id', 'in', array_column($logs, 'id'))
                    ->update(['status' => 'revoked', 'claim_status' => 1, 'remark' => '批次撤销回收资格']);
                $task->revoke_num = (int)$task->revoke_num + $count;
                if ((int)$task->claim_mode === 1) {
                    $task->claim_pending = max(0, (int)$task->claim_pending - $count);
                }
                $task->save();
                // 盲盒空投独立账原子回补
                $back = Db::name('nft_blindbox')->where('id', $task->blindbox_id)
                    ->where('airdropped', '>=', $count)
                    ->dec('airdropped', $count)->update();
                if (!$back) {
                    throw new \RuntimeException('盲盒空投账回补异常（账面不足 ' . $count . '）');
                }
                Db::commit();
            } catch (Throwable $e) {
                Db::rollback();
                $this->error('撤销失败：' . $e->getMessage());
            }
            OperLog::record('空投管理', '撤销批次', '活动#' . $id, $task->title . '，回收开盒资格 ' . $count . ' 份');
            $this->success('撤销完成，共回收 ' . $count . ' 份开盒资格（盲盒可投量已回补，可再次执行以补发差额）');
        }

        // 仅回收「持有中」的持仓：未寄售（is_locked=0）、未销毁（status=normal）
        $holds = Db::name('nft_user_collection')
            ->where('source', 'airdrop')
            ->where('source_id', $id)
            ->where('status', 'normal')
            ->where('is_locked', 0)
            ->field('id,user_id,collection_id,token_id')
            ->select()
            ->toArray();
        if (!$holds) {
            $this->error('没有可回收的持仓（已寄售/锁定的部分不可回收）');
        }

        $collection = Db::name('nft_collection')->where('id', $task->collection_id)->find();
        $count = 0;
        Db::startTrans();
        try {
            $holdIds = array_column($holds, 'id');
            Db::name('nft_user_collection')->where('id', 'in', $holdIds)->delete();
            // 发放明细标记为已撤销（对账依据）；待领取状态一并复位
            Db::name('nft_airdrop_log')->where('airdrop_id', $id)
                ->where('user_collection_id', 'in', $holdIds)
                ->update(['status' => 'revoked', 'claim_status' => 1]);
            // 写链上回收记录
            foreach ($holds as $h) {
                Db::name('nft_chain_log')->insert([
                    'type'             => 'burn',
                    'collection_id'    => $h['collection_id'],
                    'user_id'          => $h['user_id'],
                    'token_id'         => $h['token_id'],
                    'contract_address' => $collection['chain_address'] ?? '',
                    'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                    'block_number'     => random_int(1000000, 9999999),
                    'status'           => 'success',
                    'chain_response'   => json_encode(['revoked' => true, 'airdrop_id' => $id], JSON_UNESCAPED_UNICODE),
                    'remark'           => '空投批次撤销回收，活动：' . $task->title,
                    'createtime'       => time(),
                    'updatetime'       => time(),
                ]);
                $count++;
            }
            // 撤销计数与库存回补（份额回到可发放池）；待领取数同步扣减
            $task->revoke_num = (int)$task->revoke_num + $count;
            if ((int)$task->claim_mode === 1) {
                $task->claim_pending = max(0, (int)$task->claim_pending - $count);
            }
            $task->save();
            if ($collection) {
                Db::name('nft_collection')->where('id', $task->collection_id)
                    ->where('stock', '>=', 0)->inc('stock', $count)->update();
                \app\admin\model\nft\StockLog::record((int) $task->collection_id, 2, $count, '空投撤销：' . $task->title);
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('撤销失败：' . $e->getMessage());
        }

        OperLog::record('空投管理', '撤销批次', '活动#' . $id, $task->title . '，回收 ' . $count . ' 份');
        $this->success('撤销完成，共回收 ' . $count . ' 份持仓（库存已回补，可再次执行以补发差额）');
    }

    /**
     * 按用户回收（明细级，对齐 houtai 规格：不必整批撤销，勾选明细逐条回收）
     * 盲盒任务：回收开盒资格，盲盒可投量即时回补；藏品任务：回收持仓，库存回池
     * POST: log_ids/a 明细ID数组，仅可回收「成功发放且未使用」的记录
     */
    public function revokeUser(): void
    {
        $logIds = $this->request->post('log_ids/a', []);
        if (!$logIds) {
            $this->error('请勾选要回收的发放明细');
        }

        $logs = Db::name('nft_airdrop_log')->where('id', 'in', $logIds)
            ->where('status', 'success')->field('id,airdrop_id,user_id,target_type,blindbox_id,user_collection_id')->select()->toArray();
        if (!$logs) {
            $this->error('没有可回收的明细（仅「成功发放」且未被使用的记录可回收；已开盒/已撤销的不可回收）');
        }

        // 以第一条明细归属的任务为准（同一任务内批量勾选）
        $airdropIds = array_unique(array_column($logs, 'airdrop_id'));
        if (count($airdropIds) > 1) {
            $this->error('一次只能回收同一空投任务的明细，请分任务操作');
        }
        $airdropId = (int) $logs[0]['airdrop_id'];
        $task      = $this->model->find($airdropId);
        if (!$task) {
            $this->error('所属空投任务不存在');
        }
        $isBox = (int) $logs[0]['target_type'] === 2;

        // 分组：盲盒任务按 blindbox_id 归组；藏品任务按 collection_id 归组
        $count = 0;
        Db::startTrans();
        try {
            $logIdsOk = array_column($logs, 'id');
            Db::name('nft_airdrop_log')->where('id', 'in', $logIdsOk)
                ->update(['status' => 'revoked', 'claim_status' => 1, 'remark' => Db::raw("CONCAT(IFNULL(remark,''), '[按用户回收]')")]);
            $count = count($logs);

            if ($isBox) {
                // 开盒资格回收：盲盒空投独立账原子回补（按盒归组）
                $byBox = [];
                foreach ($logs as $l) {
                    $byBox[(int) $l['blindbox_id']] = ($byBox[(int) $l['blindbox_id']] ?? 0) + 1;
                }
                foreach ($byBox as $boxId => $n) {
                    $back = Db::name('nft_blindbox')->where('id', $boxId)
                        ->where('airdropped', '>=', $n)->dec('airdropped', $n)->update();
                    if (!$back) {
                        throw new \RuntimeException('盲盒#' . $boxId . ' 空投账回补异常（账面不足 ' . $n . '）');
                    }
                }
            } else {
                // 持仓回收：仅「持有中且未锁定」，删持仓 + 库存回池 + 链上记录
                $holdIds = array_filter(array_column($logs, 'user_collection_id'));
                $holds   = $holdIds ? Db::name('nft_user_collection')->where('id', 'in', $holdIds)
                    ->where('status', 'normal')->where('is_locked', 0)
                    ->field('id,user_id,collection_id,token_id,chain_address')->select()->toArray() : [];
                if (count($holds) < count($holdIds)) {
                    throw new \RuntimeException('部分持仓已寄售/锁定/销毁，不可回收，请刷新后重新勾选');
                }
                if ($holds) {
                    Db::name('nft_user_collection')->where('id', 'in', array_column($holds, 'id'))->delete();
                    $byCol = [];
                    foreach ($holds as $h) {
                        $byCol[(int) $h['collection_id']][] = $h;
                    }
                    foreach ($byCol as $colId => $items) {
                        $col = Db::name('nft_collection')->where('id', $colId)->find();
                        foreach ($items as $h) {
                            Db::name('nft_chain_log')->insert([
                                'type'             => 'burn',
                                'collection_id'    => $colId,
                                'user_id'          => $h['user_id'],
                                'token_id'         => $h['token_id'],
                                'contract_address' => $col['chain_address'] ?? '',
                                'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                                'block_number'     => random_int(1000000, 9999999),
                                'status'           => 'success',
                                'chain_response'   => json_encode(['revoked' => true, 'airdrop_id' => $airdropId, 'per_user' => true], JSON_UNESCAPED_UNICODE),
                                'remark'           => '空投按用户回收，活动：' . $task->title,
                                'createtime'       => time(),
                                'updatetime'       => time(),
                            ]);
                        }
                        Db::name('nft_collection')->where('id', $colId)->inc('stock', count($items))->update();
                        \app\admin\model\nft\StockLog::record($colId, 2, count($items), '空投按用户回收：' . $task->title);
                    }
                }
            }

            // 任务计数与待领取同步
            $task->revoke_num = (int) $task->revoke_num + $count;
            if ((int) $task->claim_mode === 1) {
                $task->claim_pending = max(0, (int) $task->claim_pending - $count);
            }
            $task->save();
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('按用户回收失败：' . $e->getMessage());
        }

        OperLog::record('空投管理', '按用户回收', '活动#' . $airdropId, $task->title . '，回收 ' . $count . ' 份' . ($isBox ? '（开盒资格，可投量已回补）' : '（库存已回池）'));
        $this->success('已按用户回收 ' . $count . ' 份' . ($isBox ? '，盲盒可投量已回补' : '，库存已回池'));
    }

    /**
     * 确认领取：需领取活动的待领取持仓标记到账（C 端领取接口接入前的管理端闭环）
     */
    public function claim(): void
    {
        $id  = $this->request->post('id/d', 0);
        $task = $this->model->find($id);
        if (!$task) {
            $this->error(__('Record not found'));
        }
        if ((int) $task->claim_mode !== 1) {
            $this->error('该活动为「直接到账」方式，无需确认领取');
        }
        $pendings = Db::name('nft_airdrop_log')->where('airdrop_id', $id)
            ->where('status', 'success')->where('claim_status', 0)
            ->field('id,user_collection_id')->select();
        if ($pendings->isEmpty()) {
            $this->error('没有待领取的发放明细');
        }

        Db::startTrans();
        try {
            $logIds = array_column($pendings->toArray(), 'id');
            $ucIds  = array_filter(array_column($pendings->toArray(), 'user_collection_id'));
            Db::name('nft_airdrop_log')->where('id', 'in', $logIds)->update(['claim_status' => 1]);
            if ($ucIds) {
                Db::name('nft_user_collection')->where('id', 'in', $ucIds)->update([
                    'claim_status' => 1, 'updatetime' => time(),
                ]);
            }
            $task->claim_pending = max(0, (int) $task->claim_pending - count($logIds));
            $task->save();
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('确认领取失败：' . $e->getMessage());
        }

        OperLog::record('空投管理', '确认领取', '活动#' . $id, $task->title . '，到账 ' . count($logIds) . ' 份');
        $this->success('确认领取完成，共到账 ' . count($logIds) . ' 份');
    }

    /**
     * 定时发放懒执行：plan_time 到点的活动自动发放（进入空投列表页时触发）
     * 亦可配置外部 cron 定时请求本接口，保证无人访问时也能准点执行
     */
    private function runScheduled(): void
    {
        $tasks = $this->model->where('plan_time', 'not null')
            ->where('plan_time', '<=', time())
            ->where('status', 'normal')->select();
        foreach ($tasks as $task) {
            if ((int)$task->total_count - ((int)$task->sent_count - (int)$task->revoke_num) <= 0) {
                continue; // 份额已发完
            }
            try {
                $result = $this->executeOne($task);
                if (isset($result['n']) && $result['n'] > 0) {
                    OperLog::record('空投管理', '定时发放', '活动#' . $task->id, $task->title . '，自动发放 ' . $result['n'] . ' 份');
                }
            } catch (Throwable $e) {
                // 定时任务单活动失败不影响其它活动，留痕即可
                OperLog::record('空投管理', '定时发放', '活动#' . $task->id, '执行失败：' . $e->getMessage());
            }
        }
    }
}
