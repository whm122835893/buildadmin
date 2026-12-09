<template>
    <div class="default-main captcha-center">
        <el-alert
            title="验证码中心：分场景独立开关，开启后对应场景的登录/注册/发送验证码前需先通过验证；全部关闭时各场景不校验验证码。"
            type="info"
            show-icon
            :closable="false"
            class="captcha-alert"
        />

        <el-row :gutter="16">
            <el-col :xs="24" :md="14">
                <el-card shadow="hover" class="captcha-card">
                    <template #header><span class="card-title">场景开关</span></template>
                    <el-form label-width="170px" label-position="right" v-loading="loading">
                        <el-form-item v-for="sw in switches" :key="sw.name" :label="sw.title">
                            <el-switch v-model="sw.value" />
                            <span class="scene-tip">{{ sceneTips[sw.name] || '' }}</span>
                        </el-form-item>
                        <el-form-item label="验证码形式">
                            <el-radio-group v-model="mode">
                                <el-radio value="click">点选式（点对文字，复用后台登录验证码）</el-radio>
                                <el-radio value="graphic">字符图形（4 位数字）</el-radio>
                            </el-radio-group>
                        </el-form-item>
                        <el-form-item>
                            <el-button type="primary" :loading="saving" @click="onSave">保存配置</el-button>
                            <el-button @click="load">刷新</el-button>
                        </el-form-item>
                    </el-form>
                </el-card>
            </el-col>
            <el-col :xs="24" :md="10">
                <el-card shadow="hover" class="captcha-card">
                    <template #header><span class="card-title">配置说明</span></template>
                    <div class="help-list">
                        <p>1. 后台管理员登录：开启后管理员登录页展示验证码，未通过无法登录。</p>
                        <p>2. C端会员登录 / 注册：开启后 C 端对应接口需携带验证码参数（C 端经 nftcaptcha/enabled 探测开关与形式）。</p>
                        <p>3. 短信/邮件前置：开启后发送邮箱验证码前需先通过点选式验证码。</p>
                        <p>4. 字符图形模式仅作用于 C 端场景（nftcaptcha/image 下发 base64 图）；后台登录始终使用点选式。</p>
                        <p>5. 配置写入 config 表 captcha 组并自动清缓存，保存即生效。</p>
                    </div>
                </el-card>
            </el-col>
        </el-row>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { getCaptchaConfig, saveCaptchaConfig } from '/@/api/backend/nft/captcha'

defineOptions({
    name: 'nft/captcha',
})

const loading = ref(false)
const saving = ref(false)
const mode = ref('click')
const switches = reactive<any[]>([])
const sceneTips: Record<string, string> = {
    captcha_admin_login: '后台登录页强制校验',
    captcha_user_login: 'C 端登录接口校验',
    captcha_user_register: 'C 端注册接口校验',
    captcha_ems_send: '发送邮箱验证码前先过验证码',
}

const load = () => {
    loading.value = true
    getCaptchaConfig()
        .then((res: any) => {
            const data = res.data || {}
            mode.value = data.mode === 'graphic' ? 'graphic' : 'click'
            switches.splice(0, switches.length, ...(data.switches || []).map((s: any) => ({ ...s, value: !!s.value })))
        })
        .finally(() => {
            loading.value = false
        })
}

const onSave = () => {
    const data: Record<string, any> = { captcha_mode: mode.value }
    for (const sw of switches) {
        data[sw.name] = sw.value ? '1' : '0'
    }
    saving.value = true
    saveCaptchaConfig(data).finally(() => {
        saving.value = false
        load()
    })
}

onMounted(() => {
    load()
})
</script>

<style scoped lang="scss">
.captcha-alert {
    margin-bottom: 16px;
}
.captcha-card {
    margin-bottom: 16px;
    .card-title {
        font-size: 15px;
        font-weight: 600;
    }
}
.scene-tip {
    font-size: 12px;
    color: var(--el-text-color-secondary);
    margin-left: 12px;
}
.help-list {
    font-size: 13px;
    line-height: 1.9;
    color: var(--el-text-color-regular);
    p {
        margin: 0 0 4px;
    }
}
</style>
