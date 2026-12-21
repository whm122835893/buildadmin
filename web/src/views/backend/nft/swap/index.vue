<template>
    <div class="default-main">
        <el-card shadow="never" class="mb15">
            <div class="filter-bar">
                <el-button type="primary" @click="openCreate()">发起置换</el-button>
            </div>

            <el-table :data="list" v-loading="loading" border stripe>
                <el-table-column prop="id" label="ID" width="70" align="center" />
                <el-table-column prop="swap_no" label="置换单号" width="180" align="center" />
                <el-table-column label="用户" width="120" align="center">
                    <template #default="{ row }">{{ row.user?.nickname || '用户#' + row.user_id }}</template>
                </el-table-column>
                <el-table-column label="付出藏品" min-width="150" align="center">
                    <template #default="{ row }">
                        {{ row.outCollection?.name || '-' }} x{{ row.out_num }}
                    </template>
                </el-table-column>
                <el-table-column label="换入藏品" min-width="150" align="center">
                    <template #default="{ row }">
                        {{ row.inCollection?.name || '-' }} x{{ row.in_num }}
                    </template>
                </el-table-column>
                <el-table-column prop="status" label="状态" width="90" align="center">
                    <template #default="{ row }">
                        <el-tag :type="row.status === 1 ? 'success' : row.status === 2 ? 'danger' : 'warning'" size="small">
                            {{ ['待处理', '已完成', '已失败'][row.status] }}
                        </el-tag>
                    </template>
                </el-table-column>
                <el-table-column prop="remark" label="备注" min-width="130" align="center" show-overflow-tooltip />
                <el-table-column label="时间" width="160" align="center">
                    <template #default="{ row }">{{ timeFormat(row.createtime) }}</template>
                </el-table-column>
                <el-table-column label="操作" width="100" align="center">
                    <template #default="{ row }">
                        <el-button v-if="row.status === 0" type="danger" size="small" link @click="onMark(row)">标记失败</el-button>
                        <span v-else>-</span>
                    </template>
                </el-table-column>
            </el-table>
            <div class="pager">
                <el-pagination v-model:current-page="page" :page-size="limit" :total="total" layout="total, prev, pager, next" @current-change="loadData()" />
            </div>
        </el-card>

        <!-- 发起置换 -->
        <el-dialog v-model="createVisible" title="发起置换（立即执行）" width="600px" destroy-on-close :close-on-click-modal="false">
            <el-alert type="warning" :closable="false" class="mb15"
                title="置换立即生效：付出持仓将销毁，换入藏品扣库存发放新持仓，并落库存动账流水" />
            <el-form ref="formRef" :model="form" :rules="rules" label-width="110px">
                <el-form-item label="置换用户" prop="user_id">
                    <el-select v-model="form.user_id" filterable remote :remote-method="searchUsers" placeholder="搜索昵称/ID" style="width: 100%" @change="loadUserHolds">
                        <el-option v-for="u in userOptions" :key="u.id" :label="'#' + u.id + ' ' + u.nickname" :value="u.id" />
                    </el-select>
                </el-form-item>
                <el-form-item label="付出藏品" prop="out_collection_id">
                    <el-select v-model="form.out_collection_id" filterable style="width: 100%" @change="loadUserHolds">
                        <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                    </el-select>
                </el-form-item>
                <el-form-item label="付出数量" prop="out_num">
                    <el-input-number v-model="form.out_num" :min="1" :max="99" />
                    <span v-if="availableHolds > 0" class="form-tip">该用户可用持仓 {{ availableHolds }} 件</span>
                </el-form-item>
                <el-form-item label="换入藏品" prop="in_collection_id">
                    <el-select v-model="form.in_collection_id" filterable style="width: 100%">
                        <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name + '（库存 ' + c.stock + '）'" :value="c.id" />
                    </el-select>
                </el-form-item>
                <el-form-item label="换入数量" prop="in_num">
                    <el-input-number v-model="form.in_num" :min="1" :max="99" />
                </el-form-item>
                <el-form-item label="备注">
                    <el-input v-model="form.remark" placeholder="置换原因等" />
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="createVisible = false">取消</el-button>
                <el-button type="primary" :loading="saving" @click="onCreate">执行置换</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import type { FormItemRule } from 'element-plus'
import { buildValidatorData } from '/@/utils/validate'
import createAxios from '/@/utils/axios'
import { timeFormat } from '/@/utils/common'

const url = '/admin/nft.Swap/'

defineOptions({
    name: 'nft/swap',
})

const loading = ref(false)
const list = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const limit = 15

const createVisible = ref(false)
const saving = ref(false)
const formRef = ref()
const form = reactive({
    user_id: 0,
    out_collection_id: 0,
    out_num: 1,
    in_collection_id: 0,
    in_num: 1,
    remark: '',
})
const availableHolds = ref(0)
const userOptions = ref<any[]>([])
const collectionOptions = ref<any[]>([])

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    user_id: [buildValidatorData({ name: 'required', title: '置换用户' })],
    out_collection_id: [buildValidatorData({ name: 'required', title: '付出藏品' })],
    in_collection_id: [buildValidatorData({ name: 'required', title: '换入藏品' })],
})

const loadData = (resetPage = false) => {
    if (resetPage) page.value = 1
    loading.value = true
    createAxios({ url: url + 'index', method: 'get', params: { page: page.value, limit } })
        .then((res: any) => {
            list.value = res.data.list
            total.value = res.data.total
        })
        .finally(() => (loading.value = false))
}

const searchUsers = (keyword: string) => {
    createAxios({ url: '/admin/nft.User/index', method: 'get', params: { keyword, limit: 20 } }).then((res: any) => {
        userOptions.value = res.data.list
    })
}

const loadCollections = () => {
    createAxios({ url: '/admin/nft.Collection/index', method: 'get', params: { limit: 100 } }).then((res: any) => {
        collectionOptions.value = res.data.list
    })
}

const loadUserHolds = () => {
    availableHolds.value = 0
    if (!form.user_id || !form.out_collection_id) return
    createAxios({
        url: '/admin/nft.Usercollection/index',
        method: 'get',
        params: { user_id: form.user_id, collection_id: form.out_collection_id, status: 'normal', limit: 100 },
    }).then((res: any) => {
        availableHolds.value = res.data.total
    })
}

const openCreate = () => {
    form.user_id = 0
    form.out_collection_id = 0
    form.out_num = 1
    form.in_collection_id = 0
    form.in_num = 1
    form.remark = ''
    availableHolds.value = 0
    loadCollections()
    createVisible.value = true
}

const onCreate = () => {
    formRef.value.validate((valid: boolean) => {
        if (!valid) return
        if (form.out_collection_id === form.in_collection_id) {
            ElMessage.warning('付出与换入不能是同一藏品')
            return
        }
        ElMessageBox.confirm(
            '确认执行置换吗？付出持仓将立即销毁且不可恢复。',
            '执行确认',
            { type: 'warning' }
        ).then(() => {
            saving.value = true
            createAxios({ url: url + 'create', method: 'post', data: form })
                .then((res: any) => {
                    ElMessage.success('置换完成，单号 ' + res.data.swap_no)
                    createVisible.value = false
                    loadData()
                })
                .finally(() => (saving.value = false))
        })
    })
}

const onMark = (row: any) => {
    ElMessageBox.confirm('确定将置换单「' + row.swap_no + '」标记为失败吗？', '标记确认', { type: 'warning' }).then(() => {
        createAxios({ url: url + 'mark', method: 'post', data: { id: row.id, status: 2 } }).then(() => {
            ElMessage.success('已标记为失败')
            loadData()
        })
    })
}

onMounted(() => loadData())
</script>

<style scoped lang="scss">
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

.form-tip {
    margin-left: 8px;
    color: var(--el-text-color-secondary);
    font-size: 12px;
}

.mb15 {
    margin-bottom: 15px;
}
</style>
