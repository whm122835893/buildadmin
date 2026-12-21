<?php

namespace app\api\controller;

use Throwable;
use ba\Captcha;
use ba\ClickCaptcha;
use think\facade\Config;
use app\common\facade\Token;
use app\common\controller\Frontend;
use app\common\library\Auth as UserAuth;
use app\common\library\CaptchaCenter;
use app\api\validate\User as UserValidate;

class User extends Frontend
{
    protected array $noNeedLogin = ['checkIn', 'logout'];

    public function initialize(): void
    {
        parent::initialize();
    }

    /**
     * 会员签入(登录和注册)
     * @throws Throwable
     */
    public function checkIn(): void
    {
        $openMemberCenter = Config::get('buildadmin.open_member_center');
        if (!$openMemberCenter) {
            $this->error(__('Member center disabled'));
        }

        // 检查登录态
        if ($this->auth->isLogin()) {
            $this->success(__('You have already logged in. There is no need to log in again~'), [
                'type' => $this->auth::LOGGED_IN
            ], $this->auth::LOGIN_RESPONSE_CODE);
        }

        // 会员登录验证码开关改由「验证码中心」分场景开关控制（后台 nft/captcha 页配置）
        $userLoginCaptchaSwitch = CaptchaCenter::sceneOn('user_login');

        if ($this->request->isPost()) {
            $params = $this->request->post(['tab', 'email', 'mobile', 'username', 'password', 'keep', 'captcha', 'captchaId', 'captchaInfo', 'captchaKey', 'registerType']);

            // 提前检查 tab ，然后将以 tab 值作为数据验证场景
            if (!in_array($params['tab'] ?? '', ['login', 'register'])) {
                $this->error(__('Unknown operation'));
            }

            $validate = new UserValidate();
            try {
                $validate->scene($params['tab'])->check($params);
            } catch (Throwable $e) {
                $this->error($e->getMessage());
            }

            if ($params['tab'] == 'login') {
                // 按验证码中心配置校验（支持 click/graphic 两种形式；开关关闭时直接放行）
                $captchaMsg = CaptchaCenter::verifyRequest('user_login', $this->request);
                if ($captchaMsg !== '') {
                    $this->error($captchaMsg);
                }
                $res = $this->auth->login($params['username'], $params['password'], !empty($params['keep']));
            } elseif ($params['tab'] == 'register') {
                // 注册场景验证码（验证码中心独立开关，关闭时跳过）
                $captchaMsg = CaptchaCenter::verifyRequest('user_register', $this->request);
                if ($captchaMsg !== '') {
                    $this->error($captchaMsg);
                }
                $captchaObj = new Captcha();
                if (!$captchaObj->check($params['captcha'], $params[$params['registerType']] . 'user_register')) {
                    $this->error(__('Please enter the correct verification code'));
                }
                $res = $this->auth->register($params['username'], $params['password'], $params['mobile'], $params['email']);
            }

            if (isset($res) && $res === true) {
                $this->success(__('Login succeeded!'), [
                    'userInfo'  => $this->auth->getUserInfo(),
                    'routePath' => '/user'
                ]);
            } else {
                $msg = $this->auth->getError();
                $msg = $msg ?: __('Check in failed, please try again or contact the website administrator~');
                $this->error($msg);
            }
        }

        $this->success('', [
            'userLoginCaptchaSwitch'  => $userLoginCaptchaSwitch,
            'captchaMode'             => CaptchaCenter::mode(),
            'accountVerificationType' => get_account_verification_type()
        ]);
    }

    public function logout(): void
    {
        if ($this->request->isPost()) {
            $refreshToken = $this->request->post('refreshToken/s', '');
            if ($refreshToken) {
                $tokenData = Token::get($refreshToken);
                if ($tokenData && $tokenData['user_id'] == $this->auth->id && $tokenData['type'] == UserAuth::TOKEN_TYPE . '-refresh') {
                    Token::delete($refreshToken);
                }
            }
            $this->auth->logout();
            $this->success();
        }
    }
}
