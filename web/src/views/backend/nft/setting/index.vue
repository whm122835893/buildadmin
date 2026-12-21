<template>
    <div class="default-main setting-center">
        <el-alert title="运营参数按分组统一管理，仅超级管理员可访问；修改后立即生效。" type="info" show-icon :closable="false" class="setting-alert" />

        <el-row :gutter="16">
            <el-col :xs="24" :md="12">
                <el-card shadow="hover" class="setting-card">
                    <template #header><span class="card-title">平台品牌</span></template>
                    <el-form label-width="130px" label-position="right">
                        <el-form-item label="平台名称">
                            <el-input v-model="brand.site_name" placeholder="请输入平台名称" maxlength="50" />
                        </el-form-item>
                        <el-form-item label="平台Logo">
                            <FormItem type="image" v-model="brand.site_logo" prop="site_logo" />
                        </el-form-item>
                        <el-form-item label="平台简介">
                            <el-input v-model="brand.site_desc" type="textarea" :rows="2" placeholder="请输入平台简介" maxlength="200" />
                        </el-form-item>
                        <el-form-item label="客服联系方式">
                            <el-input v-model="brand.customer_service" placeholder="如：微信号 / QQ群 / 邮箱" maxlength="100" />
                        </el-form-item>
                        <el-form-item label="C端主题色">
                            <div class="theme-picker">
                                <span
                                    v-for="[c, n] in THEME_PRESETS"
                                    :key="c"
                                    class="theme-dot"
                                    :class="{ active: (brand.theme_color || '').toLowerCase() === c }"
                                    :style="{ background: c }"
                                    :title="n"
                                    @click="onPickTheme(c)"
                                ></span>
                                <el-color-picker v-model="brand.theme_color" @change="onPickTheme" title="自定义色值（与 C 端取色一致）" />
                                <span class="theme-now">{{ (brand.theme_color || '#4A8FF7').toUpperCase() }}</span>
                            </div>
                        </el-form-item>
                        <el-form-item label="C端辅色">
                            <div class="theme-picker">
                                <el-color-picker v-model="brand.site_accent" title="C端辅色（留空 = 主色派生）" />
                                <el-button size="small" link type="primary" @click="brand.site_accent = ''">清空（主色派生）</el-button>
                                <span class="theme-now">{{ (brand.site_accent || '未设置').toUpperCase() }}</span>
                            </div>
                        </el-form-item>
                        <el-form-item label="C端背景模式">
                            <el-radio-group v-model="brand.site_bg_mode">
                                <el-radio value="light">浅色</el-radio>
                                <el-radio value="dark">深色</el-radio>
                                <el-radio value="system">跟随系统</el-radio>
                            </el-radio-group>
                        </el-form-item>
                        <el-form-item label="后台配色模式">
                            <el-radio-group v-model="brand.theme_mode" @change="onModeChange">
                                <el-radio value="sync_c">跟随 C 端主色</el-radio>
                                <el-radio value="custom">自主配色</el-radio>
                            </el-radio-group>
                        </el-form-item>
                        <el-form-item v-if="brand.theme_mode === 'custom'" label="后台页面主色">
                            <div class="theme-picker">
                                <span
                                    v-for="[c, n] in THEME_PRESETS"
                                    :key="c"
                                    class="theme-dot"
                                    :class="{ active: (brand.theme_page_color || '').toLowerCase() === c }"
                                    :style="{ background: c }"
                                    :title="n"
                                    @click="onPickPageColor(c)"
                                ></span>
                                <el-color-picker v-model="brand.theme_page_color" @change="onPickPageColor" title="自主配色页面主色" />
                                <span class="theme-now">{{ (brand.theme_page_color || '未设置').toUpperCase() }}</span>
                            </div>
                        </el-form-item>
                        <el-form-item v-if="brand.theme_mode === 'custom'" label="侧边栏颜色">
                            <div class="theme-picker">
                                <span
                                    v-for="[c, n] in THEME_PRESETS"
                                    :key="c"
                                    class="theme-dot"
                                    :class="{ active: (brand.theme_side_color || '').toLowerCase() === c }"
                                    :style="{ background: c }"
                                    :title="n"
                                    @click="onPickSideColor(c)"
                                ></span>
                                <el-color-picker v-model="brand.theme_side_color" @change="onPickSideColor" title="自主配色侧边栏色（独立色彩通道）" />
                                <el-button size="small" link type="primary" @click="onPickSideColor('')">一键跟随页面主色</el-button>
                                <span class="theme-now">{{ (brand.theme_side_color || '跟随页面').toUpperCase() }}</span>
                            </div>
                        </el-form-item>
                    </el-form>
                </el-card>
            </el-col>
            <el-col :xs="24" :md="12" v-for="group in groups" :key="group.name">
                <el-card shadow="hover" class="setting-card">
                    <template #header><span class="card-title">{{ group.title }}</span></template>
                    <el-form label-width="130px" label-position="right">
                        <el-form-item v-for="item in group.items" :key="item.name" :label="item.title">
                            <el-input v-model="item.value" placeholder="请输入" />
                        </el-form-item>
                    </el-form>
                </el-card>
            </el-col>
        </el-row>

        <div class="setting-footer">
            <el-button type="primary" :loading="saving" @click="onSave">保存全部参数</el-button>
        </div>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { getSettings, saveSettings } from '/@/api/backend/nft/setting'
import FormItem from '/@/components/formItem/index.vue'
import { applyAdminTheme, applyNftSidebar, applyScheme, THEME_PRESETS } from '/@/utils/nftTheme'

defineOptions({
    name: 'nft/setting',
})

const brand = reactive<Record<string, any>>({
    site_name: '',
    site_logo: '',
    site_desc: '',
    customer_service: '',
    theme_color: '#4a8ff7',
    site_accent: '',
    site_bg_mode: 'light',
    theme_mode: 'sync_c',
    theme_page_color: '',
    theme_side_color: '',
})
const groups = ref<any[]>([])
const saving = ref(false)

const load = () => {
    getSettings().then((res) => {
        const data = res.data || {}
        Object.assign(brand, data.brand || {})
        groups.value = data.groups || []
    })
}

const onPickTheme = (color: string | null) => {
    if (color) applyAdminTheme(color)
}

// 配色模式切换即时预览：sync_c=回 C 端主色；custom=页面色/侧边栏色独立生效
const onModeChange = () => {
    if (brand.theme_mode === 'custom') {
        applyAdminTheme(brand.theme_page_color || brand.theme_color)
        applyNftSidebar(brand.theme_side_color || '')
    } else {
        applyAdminTheme(brand.theme_color)
        applyNftSidebar('')
    }
}

const onPickPageColor = (color: string | null) => {
    if (color) applyAdminTheme(color)
}

// 侧边栏色独立通道：空值 = 一键跟随页面主色
const onPickSideColor = (color: string | null) => {
    brand.theme_side_color = color || ''
    applyNftSidebar(brand.theme_side_color)
}

const onSave = () => {
    const data: Record<string, any> = { ...brand }
    for (const group of groups.value) {
        for (const item of group.items || []) {
            data[item.name] = item.value
        }
    }
    saving.value = true
    saveSettings(data)
        .then(() => {
            applyScheme(brand.theme_mode || 'sync_c', brand.theme_page_color || '', brand.theme_side_color || '', brand.theme_color || '')
            load()
        })
        .finally(() => (saving.value = false))
}

onMounted(() => {
    load()
    // 读取已保存的主题色并应用（持久生效）
    setTimeout(() => {
        if (brand.theme_color) applyAdminTheme(brand.theme_color)
    }, 300)
})
</script>

<style scoped lang="scss">
.setting-alert {
    margin-bottom: 16px;
}
.setting-card {
    margin-bottom: 16px;
    .card-title {
        font-size: 15px;
        font-weight: 600;
    }
}
.theme-picker {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    .theme-dot {
        width: 28px;
        height: 28px;
        border-radius: 50%;
        cursor: pointer;
        border: 2px solid transparent;
        box-shadow: 0 1px 4px rgba(0, 0, 0, 0.15);
        transition: transform 0.15s;
        &:hover {
            transform: scale(1.12);
        }
        &.active {
            border-color: var(--el-color-primary);
            transform: scale(1.12);
        }
    }
    .theme-now {
        font-size: 13px;
        color: var(--el-text-color-secondary);
    }
}
.setting-footer {
    padding: 4px 0 12px;
}
</style>
