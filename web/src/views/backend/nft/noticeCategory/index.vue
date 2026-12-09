<template>
    <div class="default-main notice-category">
        <el-alert
            title="公告分类：维护公告的分类维度；分类下的公告清空后才可删除，隐藏的分类不影响已有公告展示。"
            type="info"
            show-icon
            :closable="false"
            class="nc-alert"
        />

        <el-card shadow="hover" class="nc-card">
            <template #header>
                <div class="card-head">
                    <span class="card-title">分类列表（{{ list.length }} 个）</span>
                    <el-button size="small" type="primary" @click="openForm()">添加分类</el-button>
                </div>
            </template>
            <el-table :data="list" v-loading="loading" border stripe>
                <el-table-column prop="id" label="ID" width="60" align="center" />
                <el-table-column prop="title" label="分类名称" min-width="140" align="center" />
                <el-table-column prop="notice_count" label="在用公告数" width="110" align="center">
                    <template #default="{ row }">
                        <el-tag :type="row.notice_count > 0 ? 'primary' : 'info'" size="small">{{ row.notice_count }}</el-tag>
                    </template>
                </el-table-column>
                <el-table-column prop="weigh" label="权重" width="80" align="center" />
                <el-table-column label="状态" width="90" align="center">
                    <template #default="{ row }">
                        <el-switch :model-value="row.status == 1" @change="(v: any) => onToggle(row, v)" />
                    </template>
                </el-table-column>
                <el-table-column label="创建时间" width="170" align="center">
                    <template #default="{ row }">{{ timeFormat(row.createtime) }}</template>
                </el-table-column>
                <el-table-column label="操作" width="150" align="center">
                    <template #default="{ row }">
                        <el-button size="small" text type="primary" @click="openForm(row)">编辑</el-button>
                        <el-button size="small" text type="danger" @click="onDel(row)">删除</el-button>
                    </template>
                </el-table-column>
            </el-table>
        </el-card>

        <el-dialog v-model="formVisible" :title="form.id ? '编辑分类' : '添加分类'" width="440px" destroy-on-close :close-on-click-modal="false">
            <el-form label-width="100px">
                <el-form-item label="分类名称" required>
                    <el-input v-model="form.title" placeholder="如：公告 / 活动 / 系统" maxlength="50" />
                </el-form-item>
                <el-form-item label="权重">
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
import { timeFormat } from '/@/utils/common'
import { getNoticeCategoryList, saveNoticeCategory, delNoticeCategory, toggleNoticeCategoryStatus } from '/@/api/backend/nft/noticeCategory'

defineOptions({
    name: 'nft/noticeCategory',
})

const loading = ref(false)
const saving = ref(false)
const formVisible = ref(false)
const list = ref<any[]>([])

const defaultForm = () => ({ id: 0, title: '', weigh: 50, status: 1 })
const form = reactive(defaultForm())

const load = () => {
    loading.value = true
    getNoticeCategoryList()
        .then((res: any) => {
            list.value = res.data?.list || []
        })
        .finally(() => {
            loading.value = false
        })
}

const openForm = (row?: any) => {
    Object.assign(form, defaultForm())
    if (row) {
        Object.assign(form, { id: row.id, title: row.title, weigh: Number(row.weigh) || 0, status: Number(row.status) || 0 })
    }
    formVisible.value = true
}

const onSave = () => {
    if (!form.title.trim()) {
        ElMessage.warning('请输入分类名称')
        return
    }
    saving.value = true
    saveNoticeCategory({ ...form, title: form.title.trim() })
        .then(() => {
            formVisible.value = false
            load()
        })
        .finally(() => {
            saving.value = false
        })
}

const onToggle = (row: any, v: any) => {
    toggleNoticeCategoryStatus(row.id, v ? 1 : 0).then(() => load())
}

const onDel = (row: any) => {
    ElMessageBox.confirm('确认删除分类「' + row.title + '」？在用分类（含公告）不可删除。', '删除确认', { type: 'warning' })
        .then(() => delNoticeCategory(row.id))
        .then(() => load())
        .catch(() => {})
}

onMounted(() => {
    load()
})
</script>

<style scoped lang="scss">
.nc-alert {
    margin-bottom: 16px;
}
.nc-card {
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
.form-tip {
    font-size: 12px;
    color: var(--el-text-color-secondary);
    margin-left: 10px;
}
</style>
