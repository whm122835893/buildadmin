<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 寄售手续费率 -->
        <el-card shadow="hover" class="fee-card">
            <div class="fee-row">
                <span class="fee-title">寄售手续费率</span>
                <el-input v-model="feeRate" style="width: 130px" placeholder="0~100">
                    <template #append>%</template>
                </el-input>
                <el-button type="primary" size="small" :loading="feeSaving" @click="onSaveFee">保存</el-button>
                <span class="fee-tip">新成交寄售单按新费率结算；仅超级管理员可修改（0~100，最多两位小数）</span>
            </div>
        </el-card>

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'sn' })"
        />

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, ref, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url, getFee, saveFee } from '/@/api/backend/nft/consignment'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { ElMessage } from 'element-plus'
import { useI18n } from 'vue-i18n'

defineOptions({
    name: 'nft/consignment',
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
            prop: 'sn',
            label: '寄售单号',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'user.nickname',
            label: '寄售人',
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
            prop: 'price',
            label: '寄售价',
            align: 'center',
            operator: 'RANGE'
        },
{
            prop: 'status',
            label: '状态',
            align: 'center',
            render: 'tag',
            custom: { pending: 'warning', onsale: 'success', sold: 'primary', offline: 'info', cancelled: 'danger' },
            replaceValue: { pending: '待审核', onsale: '寄售中', sold: '已售出', offline: '已下架', cancelled: '已取消' },
            operator: '='
        },
{
            prop: 'audit_time',
            label: '审核时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
{
            prop: 'sale_time',
            label: '售出时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
{
            prop: 'createtime',
            label: '申请时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
            {
                label: '操作',
                align: 'center',
                width: '256',
                render: 'buttons',
                buttons: [
                    {
                                    render: 'tipButton',
                                    name: 'audit',
                                    icon: 'ShieldCheck',
                                    title: '通过上架',
                                    text: '通过上架',
                                    type: 'success',
                                    class: 'table-row-audit',
                                    display: (row: TableRow) => row.status == 'pending',
                                    click: (row: TableRow) => {
                                    baTable.api.postData('audit', { ids: [row.id] }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'tipButton',
                                    name: 'offline',
                                    icon: 'PackageX',
                                    title: '下架',
                                    text: '下架',
                                    type: 'warning',
                                    class: 'table-row-offline',
                                    display: (row: TableRow) => row.status == 'onsale',
                                    click: (row: TableRow) => {
                                    baTable.api.postData('offline', { ids: [row.id] }).then(() => {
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
                user_collection_id: 0,
                price: 0,
                status: 'pending'
        },
    }
)

provide('baTable', baTable)

// 手续费率
const feeRate = ref('')
const feeSaving = ref(false)
const loadFee = () => {
    getFee().then((res: any) => {
        feeRate.value = String(res.data?.rate ?? '')
    })
}
const onSaveFee = () => {
    const rate = String(feeRate.value || '').trim()
    if (rate === '' || !/^(0|[1-9]\d{0,2})(\.\d{1,2})?$/.test(rate) || parseFloat(rate) > 100) {
        ElMessage.warning('手续费率不合法，应为 0~100 的数字（最多两位小数）')
        return
    }
    feeSaving.value = true
    saveFee(rate)
        .then(() => loadFee())
        .finally(() => (feeSaving.value = false))
}

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
    loadFee()
})
</script>

<style scoped lang="scss">
.fee-card {
    margin-bottom: 16px;
    :deep(.el-card__body) {
        padding: 14px 18px;
    }
    .fee-row {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }
    .fee-title {
        font-size: 14px;
        font-weight: 600;
    }
    .fee-tip {
        font-size: 12px;
        color: var(--el-text-color-secondary);
    }
}
</style>
