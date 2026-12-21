<?php

namespace app\admin\controller\nft;

use app\admin\model\nft\Thirdparty as ThirdpartyModel;
use app\admin\model\nft\OperLog;

/**
 * 支付渠道（对齐 houtai thirdparty 表标准）
 * 渠道参数 JSON（如 sys_id/merchant_id/private_key/cert_sn/gateway）+ 启用开关 + 排序
 * C 端按启用渠道展示支付方式
 */
class Thirdparty extends Base
{
    /**
     * @var object
     * @phpstan-var ThirdpartyModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'name,channel';

    protected string|array $defaultSortField = 'weigh,desc';

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new ThirdpartyModel();
    }

    /**
     * 新增/编辑：校验渠道参数必须为合法 JSON
     */
    public function add(): void
    {
        if ($this->request->isPost()) {
            $this->validateConfig();
        }
        parent::add();
    }

    public function edit(): void
    {
        if ($this->request->isPost()) {
            $this->validateConfig();
        }
        parent::edit();
    }

    private function validateConfig(): void
    {
        // 框架默认过滤器会转义引号（&quot;），解码后还原 JSON 原文再校验
        $config = htmlspecialchars_decode((string) $this->request->post('config', ''), ENT_QUOTES);
        if ($config !== '' && !is_array(json_decode($config, true))) {
            $this->error('渠道参数必须为合法 JSON');
        }
        // 覆写请求为原文（withPostRaw 保证落库单层转义）
        $this->withPostRaw($this->request->post());
    }

    /**
     * 短信配置（对齐 houtai thirdparty.sms：参数项 + 启用开关 + 测试发送）
     * channel=sms 记录，config JSON 落库；密钥类字段保存后脱敏展示
     */
    public function sms(): void
    {
        $row = ThirdpartyModel::where('channel', 'sms')->find();
        $defaults = [
            ['name' => 'gateway',       'title' => '网关地址',       'value' => ''],
            ['name' => 'app_key',       'title' => '应用 Key',       'value' => ''],
            ['name' => 'secret_key',    'title' => '密钥 Secret',    'value' => ''],
            ['name' => 'sign_name',     'title' => '短信签名',       'value' => ''],
            ['name' => 'template_code', 'title' => '验证码模板 ID',  'value' => ''],
            ['name' => 'daily_limit',   'title' => '单用户每日上限', 'value' => '10'],
        ];
        $items  = $defaults;
        $enabled = 0;
        if ($row) {
            $enabled = (int) $row->enabled;
            $config  = json_decode((string) $row->config, true) ?: [];
            foreach ($items as &$it) {
                if (isset($config[$it['name']]) && $config[$it['name']] !== '') {
                    $it['value'] = (string) $config[$it['name']];
                }
                // 密钥类字段脱敏：仅显示尾 4 位
                if (in_array($it['name'], ['secret_key', 'app_key']) && mb_strlen($it['value']) > 8) {
                    $it['masked'] = str_repeat('*', mb_strlen($it['value']) - 4) . mb_substr($it['value'], -4);
                }
            }
            unset($it);
        }
        $this->success('', ['enabled' => $enabled, 'items' => $items]);
    }

    /**
     * 保存短信配置（enabled + items；传入空值保持原值不动，防止脱敏回显写穿）
     */
    public function smsSave(): void
    {
        $enabled = (int) $this->request->post('enabled/d', 0);
        $items   = $this->request->post('items/a', []);
        if (!is_array($items)) {
            $this->error('参数格式错误');
        }
        $row = ThirdpartyModel::where('channel', 'sms')->find();
        $old = $row ? (json_decode((string) $row->config, true) ?: []) : [];
        $config = [];
        foreach ($items as $it) {
            $name  = (string) ($it['name'] ?? '');
            $value = (string) ($it['value'] ?? '');
            if ($name === '') {
                continue;
            }
            // 脱敏值（全 * 或尾 4 位模式）不覆盖原值
            if ($value !== '' && isset($old[$name]) && str_contains($value, '*') && !str_contains($old[$name] ?? '', '*')) {
                $value = (string) $old[$name];
            }
            $config[$name] = $value;
        }
        $data = [
            'channel' => 'sms',
            'name'    => '短信通道',
            'enabled' => $enabled ? 1 : 0,
            'config'  => json_encode($config, JSON_UNESCAPED_UNICODE),
            'weigh'   => 0,
        ];
        if ($row) {
            $row->save($data);
        } else {
            ThirdpartyModel::create($data);
        }
        OperLog::record('第三方配置', '保存短信配置', 'sms', '通道' . ($enabled ? '已启用' : '已停用') . '，共 ' . count($config) . ' 项参数');
        $this->success('短信配置已保存');
    }

    /**
     * 发送测试短信（随机 6 位，缓存 5 分钟一次性消费，60s 防重发；未接网关前开发环境回显）
     */
    public function sendTest(): void
    {
        $mobile = (string) $this->request->post('mobile/s', '');
        if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            $this->error('请输入正确的手机号');
        }
        $lockKey = 'sms_test_lock_' . $mobile;
        if (cache($lockKey)) {
            $this->error('发送过于频繁，请 60 秒后再试');
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        cache('sms_test_code_' . $mobile, $code, 300);
        cache($lockKey, 1, 60);

        $row  = ThirdpartyModel::where('channel', 'sms')->find();
        $enabled = $row ? (int) $row->enabled : 0;
        $config  = $row ? (json_decode((string) $row->config, true) ?: []) : [];
        $gateway = (string) ($config['gateway'] ?? '');

        if ($enabled && $gateway !== '' && filter_var($gateway, FILTER_VALIDATE_URL)) {
            // 已配置网关：真实发送（POST JSON，具体字段以网关协议为准）
            $payload = [
                'app_key' => $config['app_key'] ?? '',
                'mobile'  => $mobile,
                'sign'    => $config['sign_name'] ?? '',
                'template' => $config['template_code'] ?? '',
                'content' => '验证码 ' . $code . '，5 分钟内有效',
            ];
            try {
                $ch = curl_init($gateway);
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
                    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 8,
                ]);
                $resp = curl_exec($ch);
                $err  = curl_error($ch);
                curl_close($ch);
                if ($resp === false) {
                    $this->error('短信网关请求失败：' . $err);
                }
                OperLog::record('第三方配置', '发送测试短信', $mobile, '网关返回：' . mb_substr((string) $resp, 0, 200));
                $this->success('测试短信已通过网关发送', ['sent' => true]);
            } catch (\Throwable $e) {
                $this->error('短信网关请求异常：' . $e->getMessage());
            }
        }
        // 未启用/未配置网关：开发环境回显验证码（仅返回本次发送的验证码）
        OperLog::record('第三方配置', '发送测试短信', $mobile, '开发环境回显（网关未启用）');
        $this->success('开发环境：网关未启用，验证码已生成（缓存 5 分钟）', ['sent' => false, 'code' => $code]);
    }
}
