<template>
    <div class="default-main">
        <el-card shadow="never" class="mb15">
            <div class="filter-bar">
                <el-select v-model="queryType" placeholder="全部类型" clearable style="width: 140px" @change="loadData(true)">
                    <el-option label="邀请" :value="1" />
                    <el-option label="签到" :value="2" />
                    <el-option label="注册" :value="3" />
                </el-select>
                <el-button type="primary" @click="openForm()">添加场次</el-button>
            </div>

            <el-table :data="list" v-loading="loading" border stripe>
                <el-table-column prop="id" label="ID" width="70" align="center" />
                <el-table-column prop="title" label="场次名称" min-width="160" align="center" />
                <el-table-column prop="type_text" label="类型" width="90" align="center">
                    <template #default="{ row }">
                        <el-tag :type="row.type === 1 ? 'primary' : row.type === 2 ? 'success' : 'warning'" size="small">
                            {{ row.type_text }}
                        </el-tag>
                    </template>
                </el-table-column>
                <el-table-column label="开始时间" width="160" align="center">
                    <template #default="{ row }">{{ row.start_time ? datetimeFormat(row.start_time) : '立即开始' }}</template>
                </el-table-column>
                <el-table-column label="结束时间" width="160" align="center">
                    <template #default="{ row }">{{ row.end_time ? datetimeFormat(row.end_time) : '常驻' }}</template>
                </el-table-column>
                <el-table-column prop="state_text" label="展示态" width="100" align="center">
                    <template #default="{ row }">
                        <el-tag :type="stateTagType(row.state)" size="small">{{ row.state_text }}</el-tag>
                    </template>
                </el-table-column>
                <el-table-column prop="rule_count" label="关联规则数" width="100" align="center" />
                <el-table-column label="人工开关" width="100" align="center">
                    <template #default="{ row }">
                        <el-switch :model-value="row.status === 1" @change="onToggle(row)" />
                    </template>
                </el-table-column>
                <el-table-column label="操作" width="160" align="center">
                    <template #default="{ row }">
                        <el-button type="primary" size="small" link @click="openForm(row)">编辑</el-button>
                        <el-button type="danger" size="small" link @click="onDel(row)">删除</el-button>
                    </template>
                </el-table-column>
            </el-table>
            <div class="pager">
                <el-pagination v-model:current-page="page" :page-size="limit" :total="total" layout="total, prev, pager, next" @current-change="loadData()" />
            </div>
        </el-card>

        <!-- 场次表单 -->
        <el-dialog v-model="formVisible" :title="formId ? '编辑场次' : '添加场次'" width="560px" destroy-on-close :close-on-click-modal="false">
            <el-form ref="formRef" :model="form" :rules="rules" label-width="110px">
                <el-form-item label="类型" prop="type">
                    <el-select v-model="form.type" style="width: 100%">
                        <el-option label="邀请" :value="1" />
                        <el-option label="签到" :value="2" />
                        <el-option label="注册" :value="3" />
                    </el-select>
                </el-form-item>
                <el-form-item label="场次名称" prop="title">
                    <el-input v-model="form.title" placeholder="如：11月签到狂欢场" />
                </el-form-item>
                <el-form-item label="开始时间">
                    <el-date-picker v-model="form.start_time" type="datetime" value-format="YYYY-MM-DD HH:mm:ss" placeholder="留空 = 立即开始" style="width: 100%" />
                </el-form-item>
                <el-form-item label="结束时间">
                    <el-date-picker v-model="form.end_time" type="datetime" value-format="YYYY-MM-DD HH:mm:ss" placeholder="留空 = 常驻" style="width: 100%" />
                </el-form-item>
                <el-form-item label="人工开关">
                    <el-switch v-model="form.status" :active-value="1" :inactive-value="0" />
                    <span class="form-tip">展示态 = 开关 × 时间窗</span>
                </el-form-item>
                <el-form-item label="差异化配置">
                    <el-input v-model="form.config" type="textarea" :rows="4" placeholder='JSON 格式，如 {"extra_chance": 1}，可留空' />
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
import { ref, reactive, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import type { FormItemRule } from 'element-plus'
import { buildValidatorData } from '/@/utils/validate'
import createAxios from '/@/utils/axios'
import { timeFormat } from '/@/utils/common'

const url = '/admin/nft.Session/'

defineOptions({
    name: 'nft/session',
})

const loading = ref(false)
const list = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const limit = 15
const queryType = ref<number | undefined>()

const formVisible = ref(false)
const formId = ref(0)
const saving = ref(false)
const formRef = ref()
const form = reactive({
    type: 2,
    title: '',
    start_time: '',
    end_time: '',
    status: 1,
    config: '',
})

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    type: [buildValidatorData({ name: 'required', title: '类型' })],
    title: [buildValidatorData({ name: 'required', title: '场次名称' })],
})

const stateTagType = (state: number) => {
    return ['info', 'primary', 'success', 'warning'][state] || 'info'
}

const datetimeFormat = (ts: number) => timeFormat(ts)

const loadData = (resetPage = false) => {
    if (resetPage) page.value = 1
    loading.value = true
    createAxios({ url: url + 'index', method: 'get', params: { type: queryType.value, page: page.value, limit } })
        .then((res: any) => {
            list.value = res.data.list
            total.value = res.data.total
        })
        .finally(() => (loading.value = false))
}

const openForm = (row?: any) => {
    formId.value = row?.id || 0
    form.type = row?.type || 2
    form.title = row?.title || ''
    form.start_time = row?.start_time ? datetimeFormat(row.start_time) : ''
    form.end_time = row?.end_time ? datetimeFormat(row.end_time) : ''
    form.status = row?.status ?? 1
    form.config = row?.config ? JSON.stringify(row.config) : ''
    formVisible.value = true
}

const onSave = () => {
    formRef.value.validate((valid: boolean) => {
        if (!valid) return
        saving.value = true
        const data: any = {
            id: formId.value,
            type: form.type,
            title: form.title,
            start_time: form.start_time,
            end_time: form.end_time,
            status: form.status,
        }
        if (form.config.trim()) {
            data.config = form.config.trim()
        }
        createAxios({ url: url + 'save', method: 'post', data })
            .then(() => {
                ElMessage.success(formId.value ? '场次已更新' : '场次已添加')
                formVisible.value = false
                loadData()
            })
            .finally(() => (saving.value = false))
    })
}

const onToggle = (row: any) => {
    createAxios({ url: url + 'toggle', method: 'post', data: { id: row.id, status: row.status === 1 ? 0 : 1 } }).then(() => {
        ElMessage.success(row.status === 1 ? '已关闭' : '已开启')
        loadData()
    })
}

const onDel = (row: any) => {
    ElMessageBox.confirm('确定删除场次「' + row.title + '」吗？删除为软删，关联规则不受影响。', '删除确认', { type: 'warning' }).then(() => {
        createAxios({ url: url + 'del', method: 'post', data: { ids: [row.id] } }).then(() => {
            ElMessage.success('已删除')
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
    align-items: center;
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
