<template>
    <div class="default-main register-page">
        <el-alert title="新人礼包 = 抽奖次数 + 藏品 + 优先购资格（可组合）；邀请人奖励类型：抽奖次数 / 藏品 / 优先购资格。C 端注册接入前可通过「手动发放」为指定用户发放（同一用户仅一次）。" type="info" show-icon :closable="false" class="page-alert" />

        <el-card shadow="never" class="config-card">
            <template #header><span>新人注册礼配置</span></template>
            <el-form label-width="170px" style="max-width: 720px">
                <el-divider content-position="left">新人礼包</el-divider>
                <el-form-item label="抽奖次数">
                    <el-input-number v-model="config.rg_chance" :min="0" :max="99" />
                </el-form-item>
                <el-form-item label="奖励藏品">
                    <el-select v-model="config.rg_collection_id" clearable filterable remote :remote-method="searchCollection" :loading="colLoading" placeholder="不发放藏品则留空">
                        <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                    </el-select>
                </el-form-item>
                <el-form-item label="优先购可用次数">
                    <el-input-number v-model="config.rg_pre_num" :min="0" :max="99" />
                </el-form-item>
                <el-form-item label="优先购目标藏品" v-if="config.rg_pre_num > 0">
                    <el-select v-model="config.rg_pre_collection_id" clearable filterable remote :remote-method="searchCollection" :loading="colLoading" placeholder="未发售藏品可预配置">
                        <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                    </el-select>
                </el-form-item>

                <el-divider content-position="left">邀请人额外奖励</el-divider>
                <el-form-item label="奖励类型">
                    <el-radio-group v-model="config.rg_inviter_type">
                        <el-radio :value="1">抽奖次数</el-radio>
                        <el-radio :value="2">藏品</el-radio>
                        <el-radio :value="3">优先购资格</el-radio>
                    </el-radio-group>
                </el-form-item>
                <el-form-item label="奖励数量/次数">
                    <el-input-number v-model="config.rg_inviter_num" :min="0" :max="99" />
                </el-form-item>
                <el-form-item label="奖励藏品" v-if="config.rg_inviter_type === 2">
                    <el-select v-model="config.rg_inviter_collection_id" clearable filterable remote :remote-method="searchCollection" :loading="colLoading">
                        <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                    </el-select>
                </el-form-item>
                <el-form-item label="优先购目标藏品" v-if="config.rg_inviter_type === 3">
                    <el-select v-model="config.rg_inviter_pre_collection_id" clearable filterable remote :remote-method="searchCollection" :loading="colLoading">
                        <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                    </el-select>
                </el-form-item>
            </el-form>
            <div style="margin-left: 170px">
                <el-button v-blur type="primary" :loading="saving" @click="saveConfig">保存配置</el-button>
            </div>
        </el-card>

        <el-card shadow="never" class="log-card">
            <template #header>
                <div class="log-head">
                    <span>发放记录</span>
                    <div>
                        <el-input v-model="keyword" placeholder="搜索用户昵称" clearable style="width: 200px; margin-right: 8px" @keyup.enter="loadLogs(1)" />
                        <el-button v-blur type="warning" @click="grantVisible = true">手动发放</el-button>
                    </div>
                </div>
            </template>
            <el-table :data="logs" border stripe v-loading="logLoading">
                <el-table-column prop="id" label="ID" width="70" align="center" />
                <el-table-column prop="nickname" label="新用户" align="center" width="140" />
                <el-table-column prop="reward" label="新人礼包" align="center" min-width="200" show-overflow-tooltip />
                <el-table-column prop="inviter_nickname" label="邀请人" align="center" width="120" />
                <el-table-column prop="inviter_reward" label="邀请人奖励" align="center" min-width="160" show-overflow-tooltip />
                <el-table-column label="状态" align="center" width="100">
                    <template #default="{ row }">
                        <el-tag :type="row.status === 1 ? 'success' : 'warning'" size="small">{{ row.status === 1 ? '已发放' : '待发放' }}</el-tag>
                    </template>
                </el-table-column>
                <el-table-column prop="createtime" label="时间" align="center" width="170">
                    <template #default="{ row }">{{ formatTime(row.createtime) }}</template>
                </el-table-column>
            </el-table>
            <el-pagination layout="total, prev, pager, next" :total="total" :page-size="pageSize" :current-page="page" @current-change="loadLogs" style="margin-top: 12px; justify-content: flex-end" />
        </el-card>

        <el-dialog v-model="grantVisible" title="手动发放注册礼" width="420px">
            <el-form label-width="90px">
                <el-form-item label="用户ID">
                    <el-input-number v-model="grantUserId" :min="1" style="width: 100%" />
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="grantVisible = false">取消</el-button>
                <el-button v-blur type="primary" :loading="granting" @click="doGrant">发放</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { getRegisterIndex, saveRegisterConfig, grantRegister } from '/@/api/backend/nft/register'
import { url } from '/@/api/backend/nft/collection'
import createAxios from '/@/utils/axios'
import { ElMessage } from 'element-plus'

defineOptions({
    name: 'nft/register',
})

const formatTime = (ts: number | null | undefined) => {
    if (!ts) return '-'
    const d = new Date(ts * 1000)
    const p = (n: number) => String(n).padStart(2, '0')
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`
}

const config = reactive({
    rg_chance: 0,
    rg_collection_id: 0,
    rg_pre_num: 0,
    rg_pre_collection_id: 0,
    rg_inviter_type: 1,
    rg_inviter_num: 0,
    rg_inviter_collection_id: 0,
    rg_inviter_pre_collection_id: 0,
})
const saving = ref(false)
const collectionOptions = ref<any[]>([])
const colLoading = ref(false)

const searchCollection = (query: string) => {
    colLoading.value = true
    createAxios({ url: url + 'index', method: 'get', params: { page: 1, limit: 20, keyword: query } })
        .then((res) => {
            collectionOptions.value = res.data.list || []
        })
        .finally(() => {
            colLoading.value = false
        })
}

const keyword = ref('')
const logs = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const pageSize = 10
const logLoading = ref(false)

const loadLogs = (p = 1) => {
    page.value = p
    logLoading.value = true
    getRegisterIndex(keyword.value, p, pageSize)
        .then((res) => {
            logs.value = res.data.logs || []
            total.value = res.data.total || 0
            if (res.data.config) {
                Object.assign(config, res.data.config)
                const names = res.data.config.collection_names || {}
                const ids = [config.rg_collection_id, config.rg_pre_collection_id, config.rg_inviter_collection_id, config.rg_inviter_pre_collection_id].filter((v: number) => v > 0)
                const merged = [...collectionOptions.value]
                ids.forEach((id: number) => {
                    if (names[id] && !merged.some((c) => c.id === id)) {
                        merged.push({ id, name: names[id] })
                    }
                })
                collectionOptions.value = merged
            }
        })
        .finally(() => {
            logLoading.value = false
        })
}

const saveConfig = () => {
    saving.value = true
    saveRegisterConfig({ ...config })
        .then(() => {
            ElMessage.success('配置已保存')
        })
        .finally(() => {
            saving.value = false
        })
}

const grantVisible = ref(false)
const grantUserId = ref(1)
const granting = ref(false)
const doGrant = () => {
    granting.value = true
    grantRegister(grantUserId.value)
        .then(() => {
            grantVisible.value = false
            loadLogs(1)
        })
        .finally(() => {
            granting.value = false
        })
}

onMounted(() => {
    loadLogs(1)
    searchCollection('')
})
</script>

<style scoped lang="scss">
.page-alert {
    margin-bottom: 16px;
}
.config-card {
    margin-bottom: 16px;
}
.log-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
}
</style>
