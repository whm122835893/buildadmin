<template>
    <div class="default-main">
        <!-- 汇总卡 -->
        <el-row :gutter="15" class="mb15">
            <el-col :span="8">
                <el-card shadow="never" class="summary-card">
                    <div class="summary-label">支出型总量</div>
                    <div class="summary-value">{{ summary.out_total }}</div>
                    <div class="summary-sub">销毁 / 置换占用 / 活动发放 / 订单扣减</div>
                </el-card>
            </el-col>
            <el-col :span="8">
                <el-card shadow="never" class="summary-card">
                    <div class="summary-label">收入型总量</div>
                    <div class="summary-value">{{ summary.in_total }}</div>
                    <div class="summary-sub">回收 / 置换回补 / 退款回补 / 后台调整</div>
                </el-card>
            </el-col>
            <el-col :span="8">
                <el-card shadow="never" class="summary-card">
                    <div class="summary-label">流水笔数</div>
                    <div class="summary-value">{{ summary.total_rows }}</div>
                    <div class="summary-sub">当前筛选范围内</div>
                </el-card>
            </el-col>
        </el-row>

        <el-card shadow="never">
            <div class="filter-bar">
                <el-select v-model="queryCollection" placeholder="全部藏品" clearable filterable style="width: 200px" @change="loadData(true)">
                    <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                </el-select>
                <el-select v-model="queryType" placeholder="全部类型" clearable style="width: 160px" @change="loadData(true)">
                    <el-option v-for="(label, key) in typeMap" :key="key" :label="label" :value="Number(key)" />
                </el-select>
                <el-button type="primary" @click="loadData(true)">查询</el-button>
            </div>

            <el-table :data="list" v-loading="loading" border stripe>
                <el-table-column prop="id" label="ID" width="70" align="center" />
                <el-table-column prop="collection_name" label="藏品" min-width="140" align="center" />
                <el-table-column prop="type_text" label="类型" width="100" align="center">
                    <template #default="{ row }">
                        <el-tag :type="row.is_increase ? 'success' : 'danger'" size="small">{{ row.type_text }}</el-tag>
                    </template>
                </el-table-column>
                <el-table-column label="变动" width="90" align="center">
                    <template #default="{ row }">
                        <span :style="{ color: row.is_increase ? 'var(--el-color-success)' : 'var(--el-color-danger)' }">
                            {{ row.num > 0 ? '+' + row.num : row.num }}
                        </span>
                    </template>
                </el-table-column>
                <el-table-column label="库存变化" width="110" align="center">
                    <template #default="{ row }">{{ row.before_stock }} → {{ row.after_stock }}</template>
                </el-table-column>
                <el-table-column prop="ref" label="关联单据/说明" min-width="180" align="center" show-overflow-tooltip />
                <el-table-column prop="admin_name" label="操作人" width="110" align="center" />
                <el-table-column label="时间" width="160" align="center">
                    <template #default="{ row }">{{ timeFormat(row.createtime) }}</template>
                </el-table-column>
            </el-table>
            <div class="pager">
                <el-pagination v-model:current-page="page" :page-size="limit" :total="total" layout="total, prev, pager, next" @current-change="loadData()" />
            </div>
        </el-card>
    </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import createAxios from '/@/utils/axios'
import { timeFormat } from '/@/utils/common'

defineOptions({
    name: 'nft/stocklog',
})

const url = '/admin/nft.Stocklog/'

const loading = ref(false)
const list = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const limit = 15
const queryCollection = ref<number | undefined>()
const queryType = ref<number | undefined>()
const summary = reactive({ out_total: 0, in_total: 0, total_rows: 0 })
const typeMap = ref<Record<string, string>>({})
const collectionOptions = ref<any[]>([])

const loadData = (resetPage = false) => {
    if (resetPage) page.value = 1
    loading.value = true
    createAxios({
        url: url + 'index',
        method: 'get',
        params: { collection_id: queryCollection.value, type: queryType.value, page: page.value, limit },
    })
        .then((res: any) => {
            list.value = res.data.list
            total.value = res.data.total
            Object.assign(summary, res.data.summary)
            typeMap.value = res.data.type_map
        })
        .finally(() => (loading.value = false))
}

const loadCollections = () => {
    createAxios({ url: '/admin/nft.Collection/index', method: 'get', params: { limit: 100 } }).then((res: any) => {
        collectionOptions.value = res.data.list
    })
}

onMounted(() => {
    loadData()
    loadCollections()
})
</script>

<style scoped lang="scss">
.summary-card {
    .summary-label {
        color: var(--el-text-color-secondary);
        font-size: 13px;
    }

    .summary-value {
        font-size: 26px;
        font-weight: 600;
        margin: 6px 0 4px;
    }

    .summary-sub {
        color: var(--el-text-color-secondary);
        font-size: 12px;
    }
}

.filter-bar {
    display: flex;
    gap: 10px;
    margin-bottom: 14px;
}

.pager {
    margin-top: 14px;
    display: flex;
    justify-content: flex-end;
}

.mb15 {
    margin-bottom: 15px;
}
</style>
