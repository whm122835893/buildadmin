<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay', 'sortable']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: '渠道名称' })"
        />

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />

        <!-- 短信配置卡片 -->
        <el-card shadow="never" class="sms-card">
            <template #header>
                <div class="sms-head">
                    <span class="sms-title">短信配置</span>
                    <el-tag :type="sms.enabled ? 'success' : 'info'" size="small">{{ sms.enabled ? '已启用' : '未启用' }}</el-tag>
                </div>
            </template>
            <el-form label-width="130px">
                <el-form-item v-for="item in sms.items" :key="item.name" :label="item.title">
                    <el-input v-model="item.value" :placeholder="item.masked ? '已保存（输入新值覆盖）' : ''" style="width: 340px" />
                    <span v-if="item.masked" class="sms-masked">已保存：{{ item.masked }}</span>
                </el-form-item>
                <el-form-item label="启用通道">
                    <el-switch v-model="sms.enabledBool" active-text="启用" inactive-text="停用" />
                </el-form-item>
                <el-form-item label="测试发送">
                    <el-input v-model="testPhone" placeholder="测试手机号" style="width: 200px" />
                    <el-button v-blur type="primary" plain style="margin-left: 10px" @click="onSendTest">发送测试短信</el-button>
                </el-form-item>
            </el-form>
            <div class="sms-tip">用于注册/登录验证码、高危操作二次校验与业务通知；单用户每日上限防止短信轰炸。未接入短信网关前验证码为开发环境回显。</div>
            <template #footer>
                <el-button v-blur type="primary" :loading="smsSaving" @click="onSmsSave">保存本组</el-button>
            </template>
        </el-card>
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/thirdparty'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import { getSmsConfig, saveSmsConfig, sendSmsTest } from '/@/api/backend/nft/thirdparty'
import { ElMessage, ElMessageBox } from 'element-plus'
import { ref } from 'vue'

defineOptions({
    name: 'nft/thirdparty',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')

const baTable = new baTableClass(
    new baTableApi(url),
    {
        column: [
            {
                prop: 'channel',
                label: '渠道类别',
                align: 'center',
                render: 'tag',
                custom: { pay: 'primary', sms: 'success' },
                replaceValue: { pay: '支付', sms: '短信' },
                operator: '='
            },
            {
                prop: 'name',
                label: '渠道名称',
                align: 'center',
                operator: 'LIKE'
            },
            {
                prop: 'enabled',
                label: '启用',
                align: 'center',
                render: 'tag',
                custom: { 1: 'success', 0: 'info' },
                replaceValue: { 1: '已启用', 0: '已停用' },
                operator: '='
            },
            {
                prop: 'weigh',
                label: '排序',
                align: 'center',
                sortable: 'custom'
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
                buttons: defaultOptButtons(['weigh-sort', 'edit', 'delete']),
                operator: false,
            }
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: {
            channel: 'pay',
            enabled: 1,
            weigh: 0,
        },
    }
)

const sms = ref<any>({ enabled: 0, enabledBool: false, items: [] })
const smsSaving = ref(false)
const testPhone = ref('')

const loadSms = () => {
    getSmsConfig().then((res: any) => {
        const d = res.data
        sms.value = { enabled: d.enabled, enabledBool: d.enabled === 1, items: d.items }
    })
}

const onSmsSave = () => {
    smsSaving.value = true
    saveSmsConfig(sms.value.enabledBool ? 1 : 0, sms.value.items)
        .then(() => {
            ElMessage.success('短信配置已保存')
            loadSms()
        })
        .finally(() => {
            smsSaving.value = false
        })
}

const onSendTest = () => {
    if (!/^1[3-9]\d{9}$/.test(testPhone.value)) {
        ElMessage.error('请输入正确的手机号')
        return
    }
    sendSmsTest(testPhone.value).then((res: any) => {
        const d = res.data || {}
        if (d.sent) {
            ElMessage.success('测试短信已通过网关发送')
        } else {
            ElMessageBox.alert(`开发环境：网关未启用，本次验证码 ${d.code}（缓存 5 分钟，一次性消费）`, '发送结果', { type: 'info' })
        }
    })
}

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
    loadSms()
})
</script>

<style scoped lang="scss">
.sms-card {
    margin-top: 16px;
    .sms-head {
        display: flex;
        align-items: center;
        gap: 10px;
        .sms-title {
            font-size: 15px;
            font-weight: 600;
        }
    }
    .sms-masked {
        margin-left: 10px;
        font-size: 12px;
        color: var(--el-text-color-secondary);
    }
    .sms-tip {
        font-size: 12px;
        color: var(--el-text-color-secondary);
        line-height: 1.8;
    }
}
</style>
