<template>
    <div class="default-main">
        <el-alert
            class="trash-alert"
            title="所有删除均为软删除：先入回收站，可随时恢复；彻底删除后不可恢复。子数据（各类记录日志）随主体保留，恢复后自动关联。"
            type="info"
            show-icon
            :closable="false"
        />

        <div class="nft-toolbar">
            <el-select v-model="type" clearable placeholder="全部类型" style="width: 150px" @change="load(1)">
                <el-option v-for="(label, key) in types" :key="key" :label="label" :value="key" />
            </el-select>
            <el-input v-model="keyword" placeholder="搜索名称" clearable style="width: 200px; margin-left: 10px" @keyup.enter="load(1)" @clear="load(1)" />
            <el-button v-blur type="primary" style="margin-left: 10px" @click="load(1)">查询</el-button>
            <span style="flex: 1"></span>
            <el-button v-blur type="danger" :disabled="!total" @click="onClear">清空回收站</el-button>
        </div>

        <el-table :data="list" border stripe v-loading="loading">
            <el-table-column prop="id" label="ID" width="70" align="center" />
            <el-table-column prop="type_name" label="类型" align="center" width="110">
                <template #default="{ row }">
                    <el-tag size="small">{{ row.type_name }}</el-tag>
                </template>
            </el-table-column>
            <el-table-column prop="name" label="名称" align="center" min-width="200" show-overflow-tooltip />
            <el-table-column prop="ref_id" label="原ID" align="center" width="80" />
            <el-table-column prop="admin_name" label="删除人" align="center" width="120" />
            <el-table-column prop="deleted_at" label="删除时间" align="center" width="170">
                <template #default="{ row }">{{ formatTime(row.deleted_at) }}</template>
            </el-table-column>
            <el-table-column label="操作" align="center" width="180" fixed="right">
                <template #default="{ row }">
                    <el-button link type="primary" @click="onRestore(row)">恢复</el-button>
                    <el-button link type="danger" @click="onPurge(row)">彻底删除</el-button>
                </template>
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
import { ElMessageBox, ElMessage } from 'element-plus'
import { getTrashList, restoreTrash, purgeTrash, clearTrash } from '/@/api/backend/nft/trash'

defineOptions({
    name: 'nft/trash',
})

const loading = ref(false)
const list = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const pageSize = 10
const type = ref('')
const keyword = ref('')
const types = ref<Record<string, string>>({})

const formatTime = (ts: number) => {
    if (!ts) return '-'
    return new Date(ts * 1000).toLocaleString('zh-CN', { hour12: false })
}

const load = (p = 1) => {
    page.value = p
    loading.value = true
    getTrashList({ type: type.value, keyword: keyword.value, page: p, limit: pageSize })
        .then((res: any) => {
            list.value = res.data.list
            total.value = res.data.total
            if (res.data.types) types.value = res.data.types
        })
        .finally(() => {
            loading.value = false
        })
}

const onRestore = (row: any) => {
    ElMessageBox.confirm(`确认恢复「${row.name}」到${row.type_name}列表？恢复失败时会提示 ID 冲突原因。`, '恢复确认', { type: 'warning' }).then(() => {
        restoreTrash(row.id).then(() => {
            ElMessage.success('已恢复')
            load(page.value)
        })
    })
}

const onPurge = (row: any) => {
    ElMessageBox.confirm(`彻底删除「${row.name}」后不可恢复，确认继续？`, '彻底删除', { type: 'error' }).then(() => {
        purgeTrash(row.id).then(() => {
            ElMessage.success('已彻底删除')
            load(page.value)
        })
    })
}

const onClear = () => {
    ElMessageBox.prompt('此操作将彻底删除回收站内全部记录且不可恢复。请输入「清空」确认：', '清空回收站', {
        type: 'error',
        confirmButtonText: '确认清空',
        cancelButtonText: '取消',
        inputPlaceholder: '清空',
    }).then(({ value }) => {
        clearTrash(value || '').then(() => {
            ElMessage.success('回收站已清空')
            load(1)
        })
    })
}

onMounted(() => load(1))
</script>

<style scoped>
.trash-alert {
    margin-bottom: 12px;
}
.nft-toolbar {
    display: flex;
    align-items: center;
    margin-bottom: 12px;
}
</style>
