<template>
    <div class="default-main">
        <div class="toolbar">
            <el-select v-model="activityId" clearable placeholder="全部活动" style="width: 220px" @change="load(1)">
                <el-option v-for="a in activities" :key="a.id" :label="a.title" :value="a.id" />
            </el-select>
        </div>
        <el-table :data="list" border stripe v-loading="loading">
            <el-table-column prop="id" label="ID" width="80" align="center" />
            <el-table-column prop="activity_id" label="活动ID" width="90" align="center" />
            <el-table-column prop="nickname" label="用户" align="center" width="140" />
            <el-table-column prop="prize_name" label="奖品" align="center" min-width="160" />
            <el-table-column prop="createtime" label="抽奖时间" align="center" width="170">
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
    name: 'nft/wheelLog',
})

const formatTime = (ts: number | null | undefined) => {
    if (!ts) return '-'
    const d = new Date(ts * 1000)
    const p = (n: number) => String(n).padStart(2, '0')
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`
}

const list = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const pageSize = 10
const loading = ref(false)
const activityId = ref<number | null>(null)
const activities = ref<any[]>([])

const load = (p = 1) => {
    page.value = p
    loading.value = true
    createAxios({ url: url + 'records', method: 'get', params: { page: p, limit: pageSize, activity_id: activityId.value || 0 } })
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
