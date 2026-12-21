<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'username' })"
        />

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/airdropLog'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { revokeAirdropUser } from '/@/api/backend/nft/airdropLog'
import { useI18n } from 'vue-i18n'

defineOptions({
    name: 'nft/airdropLog',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')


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
            prop: 'airdrop_id',
            label: '活动ID',
            align: 'center',
            operator: '='
        },
{
            prop: 'user_id',
            label: '用户ID',
            align: 'center',
            operator: '='
        },
{
            prop: 'username',
            label: '用户名',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'quantity',
            label: '数量',
            align: 'center'
        },
{
            prop: 'status',
            label: '状态',
            align: 'center',
            render: 'tag',
            custom: { pending: 'info', success: 'success', fail: 'danger', revoked: 'warning', used: 'primary' },
            replaceValue: { pending: '待处理', success: '成功', fail: '失败', revoked: '已撤销', used: '已开盒' },
            operator: '='
        },
{
            prop: 'claim_status',
            label: '领取状态',
            align: 'center',
            render: 'tag',
            custom: { '0': 'warning', '1': 'success' },
            replaceValue: { '0': '待领取', '1': '已到账' },
            operator: '='
        },
{
            prop: 'remark',
            label: '备注',
            align: 'center',
            operator: 'LIKE'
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
                width: '140',
                render: 'buttons',
                buttons: [
                    {
                        render: 'confirmButton',
                        name: 'revokeUser',
                        icon: 'Undo2',
                        title: '按用户回收',
                        text: '回收',
                        type: 'warning',
                        class: 'table-row-revoke-user',
                        popconfirm: {
                            title: '确认回收该用户的发放？盲盒任务将回补可投量，藏品任务库存回池',
                        },
                        display: (row: TableRow) => row.status === 'success',
                        click: (row: TableRow) => {
                            revokeAirdropUser([row.id]).then(() => {
                                baTable.getData()
                            })
                        }
                    }
                ],
                operator: false,
            }
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: {
                airdrop_id: 0,
                user_id: 0,
                quantity: 1,
                status: 'pending'
        },
    }
)

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
})
</script>

<style scoped lang="scss"></style>
