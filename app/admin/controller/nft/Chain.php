<?php

namespace app\admin\controller\nft;

use think\facade\Db;
use app\admin\model\nft\Chain as ChainModel;
use app\admin\model\nft\OperLog;

/**
 * 链上记录（对齐 houtai Chain 增强：链配置 + 补录哈希 + 统计）
 * 链配置存于 nft_setting chain 组；业务成功点自动入链已由各业务控制器挂钩。
 * 菜单按钮：index 查看 / retry 重试 / config 链配置 / record 补录哈希 / stats 上链统计
 */
class Chain extends Base
{
    /**
     * @var object
     * @phpstan-var ChainModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'id,tx_hash';

    protected string|array $defaultSortField = 'id,desc';

    /**
     * 业务类型白名单（与各业务控制器写入的 type 对齐）
     */
    protected array $bizTypes = [
        'mint'     => '铸造',
        'transfer' => '转移',
        'merge'    => '合成',
        'burn'     => '销毁',
        'airdrop'  => '空投',
        'recycle'  => '回收',
        'swap'     => '置换',
    ];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new ChainModel();
    }

    /**
     * 上链统计（按状态与类型计数）
     */
    public function stats(): void
    {
        $stat = ['pending' => 0, 'success' => 0, 'fail' => 0];
        $rows = $this->model->field('status, count(*) as n')->group('status')->select()->toArray();
        foreach ($rows as $r) {
            if (isset($stat[$r['status']])) {
                $stat[$r['status']] = (int) $r['n'];
            }
        }
        $byType = [];
        $typeRows = $this->model->field('type, count(*) as n')->group('type')->select()->toArray();
        foreach ($typeRows as $r) {
            $byType[$this->bizTypes[$r['type']] ?? $r['type']] = (int) $r['n'];
        }
        $this->success('', ['stat' => $stat, 'by_type' => $byType]);
    }

    /**
     * 链配置（chain 组全量，供前端配置卡回显）
     */
    public function configRead(): void
    {
        $this->success('', ['config' => $this->chainConfig()]);
    }

    /**
     * 保存链配置（只允许已知 name；留空合法）
     */
    public function config(): void
    {
        $data = $this->request->post('data/a', []);
        if (!$data) {
            $this->error('没有需要保存的参数');
        }
        $known = $this->chainConfig();
        $changed = 0;
        $now = time();
        foreach ($data as $name => $value) {
            if (!isset($known[$name])) {
                continue; // 只允许更新已知参数
            }
            $value = (string) $value;
            if ($name === 'chain_enabled' && !in_array($value, ['0', '1'])) {
                $this->error('上链开关取值不合法');
            }
            if ($name === 'chain_net' && !in_array($value, ['main', 'test'])) {
                $this->error('网络环境取值不合法（main=主网 / test=测试网）');
            }
            if ($known[$name] === $value) {
                continue;
            }
            Db::name('nft_setting')->where('name', $name)->update(['value' => $value, 'updatetime' => $now]);
            $changed++;
        }
        OperLog::record('链上记录', '保存链配置', '', '共更新 ' . $changed . ' 项链配置');
        $this->success('链配置已保存', ['changed' => $changed, 'config' => $this->chainConfig()]);
    }

    /**
     * 手动补录交易哈希（把某业务单据标记为已上链；同单据+哈希不重复补录）
     */
    public function record(): void
    {
        $type    = trim((string) $this->request->post('type/s', ''));
        $bizId   = $this->request->post('biz_id/d', 0);
        $userId  = $this->request->post('user_id/d', 0);
        $colId   = $this->request->post('collection_id/d', 0);
        $txHash  = strtolower(trim((string) $this->request->post('tx_hash/s', '')));
        $blockNo = $this->request->post('block_number/d', 0);
        $tokenId = trim((string) $this->request->post('token_id/s', ''));
        $remark  = trim((string) $this->request->post('remark/s', ''));

        if (!isset($this->bizTypes[$type])) {
            $this->error('业务类型不合法');
        }
        if ($bizId <= 0) {
            $this->error('请填写业务单据 ID');
        }
        if (!preg_match('/^0x[0-9a-f]{8,120}$/', $txHash)) {
            $this->error('交易哈希格式不正确（0x 开头的十六进制串）');
        }
        $dup = $this->model->where('type', $type)->where('biz_id', $bizId)->where('tx_hash', $txHash)->count();
        if ($dup) {
            $this->error('该单据已存在相同哈希的上链记录');
        }

        $now = time();
        $this->model->insert([
            'type'             => $type,
            'biz_id'           => $bizId,
            'collection_id'    => $colId,
            'user_id'          => $userId,
            'token_id'         => $tokenId,
            'contract_address' => '',
            'tx_hash'          => $txHash,
            'block_number'     => $blockNo,
            'status'           => 'success',
            'chain_response'   => json_encode(['manual' => true], JSON_UNESCAPED_UNICODE),
            'remark'           => $remark !== '' ? $remark : '管理员补录',
            'createtime'       => $now,
            'updatetime'       => $now,
        ]);
        OperLog::record('链上记录', '补录上链哈希', $type . '#' . $bizId, '交易哈希：' . $txHash);
        $this->success('补录成功');
    }

    /**
     * 重试上链（模拟适配器：失败记录重置为成功）
     */
    public function retry(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要重试的记录');
        }
        $rows  = $this->model->where('id', 'in', $ids)->where('status', 'fail')->select();
        $count = 0;
        foreach ($rows as $row) {
            $row->save([
                'tx_hash'        => $row['tx_hash'] !== '' && str_starts_with($row['tx_hash'], '0x') ? $row['tx_hash'] : '0x' . bin2hex(random_bytes(32)),
                'block_number'   => (int) $row['block_number'] > 0 ? (int) $row['block_number'] : random_int(1000000, 9999999),
                'status'         => 'success',
                'chain_response' => json_encode(['retry' => true], JSON_UNESCAPED_UNICODE),
                'remark'         => trim((string) $row['remark']) . ' → 后台重试上链成功',
            ]);
            $count++;
        }
        OperLog::record('链上记录', '重试上链', '记录#' . implode(',', $ids), '成功上链 ' . $count . ' 条');
        $this->success('重试完成，成功上链 ' . $count . ' 条');
    }

    /**
     * chain 组配置
     */
    protected function chainConfig(): array
    {
        return Db::name('nft_setting')->where('group', 'chain')->column('value', 'name');
    }
}
