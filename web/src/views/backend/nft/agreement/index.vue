<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: '协议名称/版本号' })"
        />

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />

        <!-- 版本记录抽屉 -->
        <el-drawer v-model="historyVisible" :title="historyTitle" size="480px">
            <el-table :data="historyList" border stripe v-loading="historyLoading">
                <el-table-column prop="version" label="版本" width="90" align="center" />
                <el-table-column prop="editor" label="操作人" width="100" align="center" />
                <el-table-column prop="note" label="变更说明" min-width="150" show-overflow-tooltip />
                <el-table-column prop="createtime_text" label="时间" width="160" align="center" />
            </el-table>
            <el-empty v-if="!historyLoading && !historyList.length" description="暂无历史版本（编辑协议内容或版本号后自动生成快照）" />
        </el-drawer>
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/agreement'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import { ref } from 'vue'
import { getAgreementHistory } from '/@/api/backend/nft/agreement'

defineOptions({
    name: 'nft/agreement',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')

const baTable = new baTableClass(
    new baTableApi(url),
    {
        column: [
            {
                prop: 'name',
                label: '协议名称',
                align: 'center',
                operator: 'LIKE',
                width: 200
            },
            {
                prop: 'version',
                label: '版本号',
                align: 'center',
                operator: 'LIKE',
                width: 110
            },
            {
                prop: 'effective_time',
                label: '生效时间',
                align: 'center',
                render: 'datetime',
                operator: 'RANGE',
                sortable: 'custom',
                width: 160
            },
            {
                prop: 'status',
                label: '状态',
                align: 'center',
                render: 'tag',
                custom: { 1: 'success', 0: 'info' },
                replaceValue: { 1: '生效', 0: '下线' },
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
                width: '200',
                render: 'buttons',
                buttons: [
                    {
                        render: 'tipButton',
                        name: 'history',
                        icon: 'fa fa-clock',
                        title: '版本记录',
                        text: '版本记录',
                        type: 'primary',
                        click: (row: TableRow) => {
                            openHistory(row)
                        },
                    },
                    ...defaultOptButtons(['edit', 'delete']),
                ],
                operator: false,
            }
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: {
            status: 1,
            effective_time: 0,
        },
    }
)

const historyVisible = ref(false)
const historyLoading = ref(false)
const historyList = ref<any[]>([])
const historyTitle = ref('版本记录')

const openHistory = (row: any) => {
    historyTitle.value = `${row.name} · 版本记录`
    historyVisible.value = true
    historyLoading.value = true
    getAgreementHistory(row.id)
        .then((res: any) => {
            historyList.value = res.data.list || []
        })
        .finally(() => {
            historyLoading.value = false
        })
}

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
})
</script>

<style scoped lang="scss"></style>
