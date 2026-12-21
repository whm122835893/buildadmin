<?php

namespace app\admin\controller\nft;

use app\admin\model\nft\Agreement as AgreementModel;
use app\admin\model\nft\OperLog;
use think\exception\HttpResponseException;
use think\facade\Db;

/**
 * 协议管理（对齐 houtai agreement 表标准）
 * 用户服务协议/隐私政策等，按版本管理：版本号 + 生效时间 + 状态
 * 增删改审计由 Base 统一记录
 */
class Agreement extends Base
{
    /**
     * @var object
     * @phpstan-var AgreementModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'name,version';

    protected string|array $defaultSortField = 'id,desc';

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new AgreementModel();
    }

    /**
     * 新增/编辑：生效时间归一化（datetime 字符串 → 时间戳，int 字段直接落库会被截断）
     */
    public function add(): void
    {
        if ($this->request->isPost()) {
            $this->withPostRaw($this->normalizeTimes($this->request->post()));
        }
        parent::add();
    }

    /**
     * 编辑前旧版本快照（内容或版本号变化时落历史表）
     */
    protected ?array $oldSnapshot = null;

    public function edit(): void
    {
        if ($this->request->isPost()) {
            $id = $this->request->param($this->model->getPk(), 0);
            $old = $id ? AgreementModel::find($id) : null;
            if ($old) {
                $this->oldSnapshot = [
                    'agreement_id' => (int) $old->id,
                    'version'      => (string) $old->version,
                    'content'      => (string) $old->content,
                ];
            }
            $this->withPostRaw($this->normalizeTimes($this->request->post()));
        }
        try {
            parent::edit();
        } catch (HttpResponseException $e) {
            if ($this->isSuccessful($e) && $this->oldSnapshot) {
                $new = AgreementModel::find($this->oldSnapshot['agreement_id']);
                if ($new && ((string) $new->content !== $this->oldSnapshot['content'] || (string) $new->version !== $this->oldSnapshot['version'])) {
                    $this->saveHistory($this->oldSnapshot, '编辑前快照（更新为 v' . (string) $new->version . '）');
                }
            }
            throw $e;
        }
    }

    /**
     * 写历史版本
     */
    protected function saveHistory(array $snapshot, string $note): void
    {
        $adminName = Db::name('admin')->where('id', $this->auth->id)->value('nickname');
        Db::name('nft_agreement_history')->insert([
            'agreement_id' => $snapshot['agreement_id'],
            'version'      => $snapshot['version'],
            'content'      => $snapshot['content'],
            'note'         => $note,
            'editor'       => $adminName ?: '管理员',
            'createtime'   => time(),
        ]);
        OperLog::record('协议管理', '版本快照', '协议#' . $snapshot['agreement_id'], 'v' . $snapshot['version'] . '，' . $note);
    }

    /**
     * 版本记录（历史版本列表，倒序）
     */
    public function history(): void
    {
        $id   = $this->request->get('id/d', 0);
        $rows = Db::name('nft_agreement_history')
            ->where('agreement_id', $id)
            ->field(['id', 'version', 'note', 'editor', 'createtime'])
            ->order('id', 'desc')
            ->limit(200)
            ->select()->toArray();
        foreach ($rows as &$row) {
            $row['createtime_text'] = $row['createtime'] ? date('Y-m-d H:i:s', (int) $row['createtime']) : '-';
        }
        unset($row);
        $this->success('', ['list' => $rows]);
    }

    private function normalizeTimes(array $data): array
    {
        if (isset($data['effective_time']) && $data['effective_time'] !== null && $data['effective_time'] !== '' && !is_numeric($data['effective_time'])) {
            $ts = strtotime((string) $data['effective_time']);
            if ($ts === false) {
                $this->error('生效时间格式错误');
            }
            $data['effective_time'] = $ts;
        }
        return $data;
    }
}
