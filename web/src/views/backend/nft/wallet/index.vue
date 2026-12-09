<template>
    <div class="default-main">
        <div class="nft-toolbar">
            <el-input v-model="keyword" placeholder="昵称/账号/手机号" clearable style="width: 200px" @keyup.enter="load(1)" @clear="load(1)" />
            <el-select v-model="type" clearable placeholder="全部类型" style="width: 130px; margin-left: 10px" @change="load(1)">
                <el-option v-for="(label, key) in typeMap" :key="key" :label="label" :value="key" />
            </el-select>
            <el-date-picker
                v-model="dateRange"
                type="daterange"
                range-separator="至"
                start-placeholder="开始日期"
                end-placeholder="结束日期"
                value-format="YYYY-MM-DD"
                style="width: 260px; margin-left: 10px"
                @change="load(1)"
            />
            <el-button v-blur type="primary" style="margin-left: 10px" @click="load(1)">查询</el-button>
        </div>

        <el-row :gutter="16" class="summary-row">
            <el-col :span="6">
                <el-card shadow="never"><div class="summary-label">收入合计（当前筛选）</div><div class="summary-value income">¥{{ summary.income }}</div></el-card>
            </el-col>
            <el-col :span="6">
                <el-card shadow="never"><div class="summary-label">支出合计（当前筛选）</div><div class="summary-value expense">¥{{ summary.expense }}</div></el-card>
            </el-col>
        </el-row>

        <el-table :data="list" border stripe v-loading="loading">
            <el-table-column prop="id" label="ID" width="70" align="center" />
            <el-table-column label="会员" align="center" min-width="140" show-overflow-tooltip>
                <template #default="{ row }">{{ row.nickname }}（#{{ row.user_id }}）</template>
            </el-table-column>
            <el-table-column label="类型" align="center" width="100">
                <template #default="{ row }">
                    <el-tag :type="typeTag[row.type] || 'info'" size="small">{{ typeMap[row.type] || row.type }}</el-tag>
                </template>
            </el-table-column>
            <el-table-column prop="related_no" label="关联单号" align="center" width="130" show-overflow-tooltip>
                <template #default="{ row }">{{ row.related_no || '-' }}</template>
            </el-table-column>
            <el-table-column prop="amount" label="变动金额" align="center" width="120">
                <template #default="{ row }">
                    <span :style="{ color: row.amount > 0 ? 'var(--el-color-success)' : 'var(--el-color-danger)' }">
                        {{ row.amount > 0 ? '+' : '' }}¥{{ row.amount }}
                    </span>
                </template>
            </el-table-column>
            <el-table-column label="变动前余额" align="center" width="120">
                <template #default="{ row }">¥{{ row['before'] }}</template>
            </el-table-column>
            <el-table-column label="变动后余额" align="center" width="120">
                <template #default="{ row }">¥{{ row['after'] }}</template>
            </el-table-column>
            <el-table-column prop="remark" label="备注" align="center" min-width="160" show-overflow-tooltip />
            <el-table-column prop="createtime" label="时间" align="center" width="170">
                <template #default="{ row }">{{ formatTime(row.createtime) }}</template>
            </el-table-column>
        </el-table>
        <el-pagination
            layout="total, prev, pager, next"
            :total="total"
            :page-size="pageSize"
            :current-page="page"
            @current-change="load"
            style="margin-top: 12px; justify-content: flex-end"
        />
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { getWalletLogs, typeMap, typeTag } from '/@/api/backend/nft/wallet'

const loading = ref(false)
const list = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const pageSize = 10
const keyword = ref('')
const type = ref('')
const dateRange = ref<[string, string] | null>(null)
const summary = ref({ income: '0.00', expense: '0.00' })

const formatTime = (ts: number | null | undefined) => {
    if (!ts) return ''
    return new Date(ts * 1000).toLocaleString('zh-CN', { hour12: false })
}

const load = (p = 1) => {
    page.value = p
    loading.value = true
    const params: any = { keyword: keyword.value, type: type.value, page: p, limit: pageSize }
    if (dateRange.value) {
        params.start = Math.floor(new Date(dateRange.value[0] + ' 00:00:00').getTime() / 1000)
        params.end = Math.floor(new Date(dateRange.value[1] + ' 23:59:59').getTime() / 1000)
    }
    getWalletLogs(params)
        .then((res: any) => {
            list.value = res.data.list
            total.value = res.data.total
            summary.value = res.data.summary
        })
        .finally(() => {
            loading.value = false
        })
}

onMounted(() => load(1))
</script>

<style scoped>
.nft-toolbar {
    display: flex;
    align-items: center;
    margin-bottom: 12px;
}
.summary-row {
    margin-bottom: 12px;
}
.summary-label {
    font-size: 13px;
    color: var(--el-text-color-secondary);
}
.summary-value {
    font-size: 20px;
    font-weight: 600;
    margin-top: 4px;
}
.summary-value.income {
    color: var(--el-color-success);
}
.summary-value.expense {
    color: var(--el-color-danger);
}
</style>
