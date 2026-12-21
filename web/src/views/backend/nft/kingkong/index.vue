<template>
    <div class="default-main kingkong-center">
        <el-alert
            title="C端首页金刚区：维护首页快捷入口的名称、图标、跳转、角标与适用端；隐藏的入口 C 端不再下发。"
            type="info"
            show-icon
            :closable="false"
            class="kk-alert"
        />

        <!-- 图标样式模板 -->
        <el-card shadow="hover" class="kk-card">
            <template #header>
                <div class="card-head">
                    <span class="card-title">图标样式模板</span>
                    <el-button size="small" link type="primary" @click="load">刷新</el-button>
                </div>
            </template>
            <el-radio-group v-model="shape" @change="onShapeChange">
                <el-radio-button value="circle">圆形</el-radio-button>
                <el-radio-button value="squircle">方圆</el-radio-button>
                <el-radio-button value="plain">直角</el-radio-button>
            </el-radio-group>
            <span class="shape-tip">保存后 C 端首页金刚区图标按所选模板渲染</span>
        </el-card>

        <!-- 入口列表 -->
        <el-card shadow="hover" class="kk-card">
            <template #header>
                <div class="card-head">
                    <span class="card-title">金刚区入口（{{ list.length }} 个）</span>
                    <el-button size="small" type="primary" @click="openForm()">添加入口</el-button>
                </div>
            </template>
            <el-table :data="list" v-loading="loading" size="default" border stripe>
                <el-table-column prop="id" label="ID" width="60" align="center" />
                <el-table-column label="图标" width="80" align="center">
                    <template #default="{ row }">
                        <img class="kk-icon" :src="iconSrc(row)" alt="icon" />
                    </template>
                </el-table-column>
                <el-table-column prop="title" label="入口名称" min-width="110" align="center" />
                <el-table-column prop="icon_key" label="内置图标键" width="110" align="center" />
                <el-table-column label="跳转" min-width="130" align="center">
                    <template #default="{ row }">
                        <span v-if="row.link_type === 'page'">页面：{{ row.link_value || '-' }}</span>
                        <span v-else-if="row.link_type === 'url'">外链：{{ row.link_value || '-' }}</span>
                        <span v-else>无跳转</span>
                    </template>
                </el-table-column>
                <el-table-column label="角标" width="90" align="center">
                    <template #default="{ row }">
                        <el-tag v-if="row.badge_type === 'dot'" type="danger" size="small">红点</el-tag>
                        <el-tag v-else-if="row.badge_type === 'num'" type="danger" size="small">数字 {{ row.badge_value }}</el-tag>
                        <el-tag v-else type="info" size="small">无</el-tag>
                    </template>
                </el-table-column>
                <el-table-column label="适用端" width="90" align="center">
                    <template #default="{ row }">
                        <el-tag size="small" :type="row.platform === 'all' ? 'success' : 'warning'">{{ platformText(row.platform) }}</el-tag>
                    </template>
                </el-table-column>
                <el-table-column prop="weigh" label="排序" width="80" align="center" />
                <el-table-column label="状态" width="90" align="center">
                    <template #default="{ row }">
                        <el-switch :model-value="row.status == 1" @change="(v: any) => onToggle(row, v)" />
                    </template>
                </el-table-column>
                <el-table-column label="操作" width="190" align="center">
                    <template #default="{ row }">
                        <el-button size="small" text type="primary" @click="openForm(row)">编辑</el-button>
                        <el-button size="small" text type="primary" @click="onSort(row, 10)">前移</el-button>
                        <el-button size="small" text type="danger" @click="onDel(row)">删除</el-button>
                    </template>
                </el-table-column>
            </el-table>
        </el-card>

        <!-- 编辑弹窗 -->
        <el-dialog v-model="formVisible" :title="form.id ? '编辑入口' : '添加入口'" width="560px" destroy-on-close :close-on-click-modal="false">
            <el-form label-width="110px">
                <el-form-item label="入口名称" required>
                    <el-input v-model="form.title" placeholder="如：市场 / 转赠 / 邀请" maxlength="50" />
                </el-form-item>
                <el-form-item label="内置图标" required>
                    <div class="icon-pick">
                        <span
                            v-for="key in iconKeys"
                            :key="key"
                            class="icon-item"
                            :class="{ active: form.icon_key === key }"
                            :title="key"
                            @click="form.icon_key = key"
                        >
                            <img :src="'/index.php?s=/api/nft_home/icon&key=' + key" alt="icon" />
                        </span>
                    </div>
                </el-form-item>
                <el-form-item label="自定义图标">
                    <FormItem type="image" v-model="form.icon" prop="icon" />
                    <span class="form-tip">留空 = 使用内置图标；上传后优先生效</span>
                </el-form-item>
                <el-form-item label="跳转类型">
                    <el-radio-group v-model="form.link_type">
                        <el-radio value="page">站内页面</el-radio>
                        <el-radio value="url">外部链接</el-radio>
                        <el-radio value="none">无</el-radio>
                    </el-radio-group>
                </el-form-item>
                <el-form-item v-if="form.link_type !== 'none'" label="跳转目标">
                    <el-input v-model="form.link_value" :placeholder="form.link_type === 'page' ? '页面标识，如 market / transfer / invite' : 'https://...'" maxlength="255" />
                </el-form-item>
                <el-form-item label="角标">
                    <div class="badge-row">
                        <el-select v-model="form.badge_type" style="width: 120px">
                            <el-option label="无角标" value="none" />
                            <el-option label="红点" value="dot" />
                            <el-option label="数字" value="num" />
                        </el-select>
                        <el-input-number v-if="form.badge_type === 'num'" v-model="form.badge_value" :min="0" style="width: 140px" />
                    </div>
                </el-form-item>
                <el-form-item label="适用端">
                    <el-select v-model="form.platform" style="width: 180px">
                        <el-option label="全部端" value="all" />
                        <el-option label="网页端 H5" value="h5" />
                        <el-option label="小程序" value="mp" />
                        <el-option label="APP" value="app" />
                    </el-select>
                </el-form-item>
                <el-form-item label="排序权重">
                    <el-input-number v-model="form.weigh" :min="0" style="width: 160px" />
                    <span class="form-tip">越大越靠前</span>
                </el-form-item>
                <el-form-item label="状态">
                    <el-switch v-model="form.status" :active-value="1" :inactive-value="0" active-text="显示" inactive-text="隐藏" />
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="formVisible = false">取消</el-button>
                <el-button type="primary" :loading="saving" @click="onSave">保存</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import FormItem from '/@/components/formItem/index.vue'
import { getKingkongList, saveKingkong, delKingkong, toggleKingkongStatus, sortKingkong, setKingkongShape } from '/@/api/backend/nft/kingkong'

defineOptions({
    name: 'nft/kingkong',
})

const loading = ref(false)
const saving = ref(false)
const formVisible = ref(false)
const list = ref<any[]>([])
const iconKeys = ref<string[]>([])
const shape = ref('squircle')

const defaultForm = () => ({
    id: 0,
    title: '',
    icon: '',
    icon_key: 'market',
    link_type: 'page',
    link_value: '',
    badge_type: 'none',
    badge_value: 0,
    platform: 'all',
    weigh: 50,
    status: 1,
})
const form = reactive(defaultForm())

const platformText = (p: string) => ({ all: '全部', h5: 'H5', mp: '小程序', app: 'APP' }[p] || p)

const iconSrc = (row: any) => {
    if (row.icon) return row.icon
    return '/index.php?s=/api/nft_home/icon&key=' + (row.icon_key || 'collection')
}

const load = () => {
    loading.value = true
    getKingkongList()
        .then((res: any) => {
            const data = res.data || {}
            list.value = data.list || []
            iconKeys.value = data.cfg?.icon_keys || []
            shape.value = data.cfg?.kk_icon_shape || 'squircle'
        })
        .finally(() => {
            loading.value = false
        })
}

const onShapeChange = (v: string) => {
    setKingkongShape(v)
}

const openForm = (row?: any) => {
    Object.assign(form, defaultForm())
    if (row) {
        Object.assign(form, {
            id: row.id,
            title: row.title,
            icon: row.icon,
            icon_key: row.icon_key,
            link_type: row.link_type,
            link_value: row.link_value,
            badge_type: row.badge_type,
            badge_value: Number(row.badge_value) || 0,
            platform: row.platform,
            weigh: Number(row.weigh) || 0,
            status: Number(row.status) || 0,
        })
    }
    formVisible.value = true
}

const onSave = () => {
    if (!form.title.trim()) {
        ElMessage.warning('请输入入口名称')
        return
    }
    saving.value = true
    saveKingkong({ ...form, title: form.title.trim() })
        .then(() => {
            formVisible.value = false
            load()
        })
        .finally(() => {
            saving.value = false
        })
}

const onToggle = (row: any, v: any) => {
    toggleKingkongStatus(row.id, v ? 1 : 0).then(() => load())
}

const onSort = (row: any, delta: number) => {
    sortKingkong(row.id, (Number(row.weigh) || 0) + delta).then(() => load())
}

const onDel = (row: any) => {
    ElMessageBox.confirm('确认删除入口「' + row.title + '」？删除后 C 端首页立即不再展示。', '删除确认', { type: 'warning' })
        .then(() => delKingkong(row.id))
        .then(() => load())
        .catch(() => {})
}

onMounted(() => {
    load()
})
</script>

<style scoped lang="scss">
.kk-alert {
    margin-bottom: 16px;
}
.kk-card {
    margin-bottom: 16px;
    .card-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .card-title {
        font-size: 15px;
        font-weight: 600;
    }
}
.shape-tip {
    font-size: 12px;
    color: var(--el-text-color-secondary);
    margin-left: 14px;
}
.kk-icon {
    width: 34px;
    height: 34px;
    display: block;
    margin: 0 auto;
}
.icon-pick {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    .icon-item {
        width: 44px;
        height: 44px;
        border: 1px solid var(--el-border-color);
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: border-color 0.15s;
        img {
            width: 30px;
            height: 30px;
        }
        &:hover {
            border-color: var(--el-color-primary);
        }
        &.active {
            border-color: var(--el-color-primary);
            box-shadow: 0 0 0 1px var(--el-color-primary) inset;
        }
    }
}
.badge-row {
    display: flex;
    align-items: center;
    gap: 10px;
}
.form-tip {
    font-size: 12px;
    color: var(--el-text-color-secondary);
    margin-left: 10px;
}
</style>
