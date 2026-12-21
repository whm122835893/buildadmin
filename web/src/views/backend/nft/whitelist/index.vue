<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'remark' })"
        >
            <el-button v-blur class="btns-ml-12" type="warning" plain @click="openImport">
                <Icon name="fa fa-upload" />
                <span class="table-header-operate-text">批量导入</span>
            </el-button>
            <el-button v-blur class="btns-ml-12" plain @click="onExport">
                <Icon name="fa fa-download" />
                <span class="table-header-operate-text">导出</span>
            </el-button>
        </TableHeader>

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />

        <!-- 批量导入弹窗（手动粘贴 / 从名单快照导入） -->
        <el-dialog v-model="importVisible" title="白名单批量导入" width="560px" destroy-on-close>
            <el-form label-width="110px">
                <el-form-item label="导入方式">
                    <el-radio-group v-model="importForm.mode">
                        <el-radio value="manual">手动粘贴</el-radio>
                        <el-radio value="roster">从名单导入</el-radio>
                    </el-radio-group>
                </el-form-item>
                <el-form-item label="目标藏品" required>
                    <el-select v-model="importForm.collection_id" filterable remote :remote-method="searchCollections" placeholder="搜索藏品名称" style="width: 100%">
                        <el-option v-for="c in collectionOptions" :key="c.id" :label="'#' + c.id + ' ' + c.name" :value="c.id" />
                    </el-select>
                </el-form-item>
                <el-form-item v-if="importForm.mode === 'manual'" label="用户列表" required>
                    <el-input v-model="importForm.content" type="textarea" :rows="6" placeholder="用户 ID / 手机号，每行一个（单次上限 2000 行）" />
                </el-form-item>
                <el-form-item v-else label="选择名单" required>
                    <el-select v-model="importForm.roster_id" style="width: 100%" placeholder="选择名单管理中已生成的快照名单">
                        <el-option v-for="r in rosterList" :key="r.id" :label="'#' + r.id + ' ' + r.name + '（' + r.user_count + ' 人）'" :value="r.id" />
                    </el-select>
                </el-form-item>
                <el-form-item label="限购份数">
                    <el-input-number v-model="importForm.max_qty" :min="1" style="width: 100%" />
                </el-form-item>
                <el-form-item label="有效期">
                    <el-date-picker v-model="importForm.expires" type="datetime" placeholder="留空 = 长期有效" format="YYYY-MM-DD HH:mm" value-format="YYYY-MM-DD HH:mm" style="width: 100%" />
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="importVisible = false">取消</el-button>
                <el-button type="primary" :loading="importing" @click="onImport">确认导入</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, reactive, ref, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/whitelist'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { downloadCsv } from '/@/utils/nftExport'
import { useI18n } from 'vue-i18n'
import { ElMessage } from 'element-plus'
import createAxios from '/@/utils/axios'

defineOptions({
    name: 'nft/whitelist',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')

// 批量导入（手动粘贴 / 从名单快照导入）
const importVisible = ref(false)
const importing = ref(false)
const collectionOptions = ref<any[]>([])
const rosterList = ref<any[]>([])
const importForm = reactive({
    mode: 'manual',
    collection_id: 0,
    content: '',
    roster_id: 0,
    max_qty: 1,
    expires: '',
})
const openImport = () => {
    importForm.mode = 'manual'
    importForm.collection_id = 0
    importForm.content = ''
    importForm.roster_id = 0
    importForm.max_qty = 1
    importForm.expires = ''
    importVisible.value = true
    searchCollections('')
    createAxios({ url: '/admin/nft.Roster/options', method: 'get' }).then((res: any) => {
        rosterList.value = res.data.list || []
    })
}
const searchCollections = (kw: string) => {
    createAxios({ url: '/admin/nft.Collection/index', method: 'get', params: { page: 1, limit: 20, keyword: kw } }).then((res: any) => {
        collectionOptions.value = res.data.list || []
    })
}
const onImport = () => {
    if (!importForm.collection_id) {
        ElMessage.warning('请选择目标藏品')
        return
    }
    if (importForm.mode === 'manual' && !importForm.content.trim()) {
        ElMessage.warning('请粘贴用户列表')
        return
    }
    if (importForm.mode === 'roster' && !importForm.roster_id) {
        ElMessage.warning('请选择名单')
        return
    }
    importing.value = true
    createAxios({ url: url + 'import', method: 'post', data: { ...importForm } })
        .then((res: any) => {
            importVisible.value = false
            ElMessage.success('导入完成：匹配 ' + res.data.matched + ' 人，导入 ' + res.data.imported + ' 条，跳过已存在 ' + res.data.skipped + ' 条')
            baTable.getData()
        })
        .finally(() => {
            importing.value = false
        })
}


const baTable = new baTableClass(
    new baTableApi(url),
    {
        column: [
{
            prop: 'id',
            label: 'ID',
            align: 'center',
            operator: '=',
            width: 70
        },
{
            prop: 'user.nickname',
            label: '用户',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'user.mobile',
            label: '手机号',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'collection.name',
            label: '藏品',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'max_qty',
            label: '限购份数',
            align: 'center',
            operator: '='
        },
{
            prop: 'expires',
            label: '有效期',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
{
            prop: 'expired',
            label: '过期状态',
            align: 'center',
            render: 'tag',
            custom: { '0': 'success', '1': 'danger' },
            replaceValue: { '0': '有效', '1': '已过期' },
            operator: '='
        },
{
            prop: 'remark',
            label: '备注',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'status',
            label: '状态',
            align: 'center',
            render: 'tag',
            custom: { normal: 'success', hidden: 'info' },
            replaceValue: { normal: '正常', hidden: '隐藏' },
            operator: '='
        },
{
            prop: 'createtime',
            label: '创建时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
            {
                label: '操作',
                align: 'center',
                width: '180',
                render: 'buttons',
                buttons: [
                    ...defaultOptButtons(['edit', 'delete'])
                ],
                operator: false,
            }
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: {
                status: 'normal'
        },
    }
)

const onExport = () => {
    downloadCsv('/admin/nft.Whitelist/', 'export', {}, '优先购白名单')
}

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
})
</script>

<style scoped lang="scss"></style>
