<template>
    <div class="default-main">
        <div class="toolbar">
            <el-select v-model="source" clearable placeholder="全部来源" style="width: 180px" @change="load(1)">
                <el-option v-for="(label, key) in sourceMap" :key="key" :label="label" :value="Number(key)" />
            </el-select>
            <el-select v-model="activityId" clearable placeholder="全部活动" style="width: 220px; margin-left: 10px" @change="load(1)">
                <el-option v-for="a in activities" :key="a.id" :label="a.title" :value="a.id" />
            </el-select>
        </div>
        <el-table :data="list" border stripe v-loading="loading">
            <el-table-column prop="id" label="ID" width="80" align="center" />
            <el-table-column prop="nickname" label="用户" align="center" width="140" />
            <el-table-column prop="activity_id" label="活动ID" width="90" align="center">
                <template #default="{ row }">{{ row.activity_id || '通用' }}</template>
            </el-table-column>
            <el-table-column prop="num" label="变动次数" align="center" width="110">
                <template #default="{ row }">
                    <span :style="{ color: row.num > 0 ? 'var(--el-color-success)' : 'var(--el-color-danger)' }">{{ row.num > 0 ? '+' + row.num : row.num }}</span>
                </template>
            </el-table-column>
            <el-table-column label="来源" align="center" width="110">
                <template #default="{ row }">
                    <el-tag :type="row.num > 0 ? 'success' : 'danger'" size="small">{{ sourceMap[row.source] || '未知' }}</el-tag>
                </template>
            </el-table-column>
            <el-table-column prop="ref" label="关联说明" align="center" min-width="180" show-overflow-tooltip />
            <el-table-column prop="createtime" label="时间" align="center" width="170">
                <template #default="{ row }">{{ formatTime(row.createtime) }}</template>
            </el-table-column>
        </el-table>
        <el-pagination layout="total, prev, pager, next" :total="total" :page-size="pageSize" :current-page="page" @current-change="load" style="margin-top: 12px; justify-content: flex-end" />
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { url } from '/@/api/backend/nft/wheel'
import createAxios from '/@/utils/axios'

defineOptions({
    name: 'nft/wheelChance',
})

const formatTime = (ts: number | null | undefined) => {
    if (!ts) return '-'
    const d = new Date(ts * 1000)
    const p = (n: number) => String(n).padStart(2, '0')
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`
}

const sourceMap: Record<number, string> = {
    1: '每日签到',
    2: '新人注册',
    3: '持有藏品',
    4: '邀请好友',
    5: '消耗藏品',
    6: '抽奖消耗',
    7: '后台发放',
}

const list = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const pageSize = 10
const loading = ref(false)
const source = ref<number | null>(null)
const activityId = ref<number | null>(null)
const activities = ref<any[]>([])

const load = (p = 1) => {
    page.value = p
    loading.value = true
    createAxios({ url: url + 'chances', method: 'get', params: { page: p, limit: pageSize, source: source.value ?? -1, activity_id: activityId.value || 0 } })
        .then((res) => {
            list.value = res.data.list || []
            total.value = res.data.total || 0
        })
        .finally(() => {
            loading.value = false
        })
}

onMounted(() => {
    load(1)
    createAxios({ url: url + 'index', method: 'get', params: { page: 1, limit: 100 } }).then((res) => {
        activities.value = res.data.list || []
    })
})
</script>

<style scoped lang="scss">
.toolbar {
    margin-bottom: 12px;
}
</style>
