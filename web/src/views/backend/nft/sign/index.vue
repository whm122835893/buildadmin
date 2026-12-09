<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <div class="nft-toolbar">
            <el-button v-blur type="primary" @click="configVisible = true">签到奖励配置</el-button>
            <el-button v-blur type="success" @click="openRules">阶梯规则</el-button>
            <el-button v-blur type="warning" @click="repairVisible = true">手动补签</el-button>
            <span class="toolbar-tip">基础积分 + 阶梯奖励（抽奖次数/藏品/优先购资格）+ 每月补签上限</span>
        </div>

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'user_id' })"
        />

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />

        <!-- 基础配置弹窗 -->
        <el-dialog v-model="configVisible" title="签到奖励配置" width="460px">
            <el-form label-width="150px">
                <FormItem label="每日基础积分" type="number" v-model="config.base_score" />
                <FormItem label="连续 7 天奖励积分" type="number" v-model="config.day7_bonus" />
                <FormItem label="连续 30 天奖励积分" type="number" v-model="config.day30_bonus" />
                <FormItem label="每人每月补签上限" type="number" v-model="config.repair_limit" :input-attr="{ min: 0 }" />
            </el-form>
            <template #footer>
                <el-button @click="configVisible = false">{{ t('Cancel') }}</el-button>
                <el-button v-blur type="primary" :loading="configSaving" @click="saveConfig">{{ t('Save') }}</el-button>
            </template>
        </el-dialog>

        <!-- 阶梯规则弹窗 -->
        <el-dialog v-model="rulesVisible" title="签到阶梯奖励规则" width="880px" destroy-on-close>
            <el-alert title="奖励类型：1=抽奖次数、2=藏品、3=优先购资格（需选目标藏品，未发售可预配置）。按连续签到天数命中。" type="info" show-icon :closable="false" style="margin-bottom: 12px" />
            <el-table :data="rules" border size="small">
                <el-table-column label="连续天数" width="120">
                    <template #default="{ row }"><el-input-number v-model="row.day_num" size="small" :min="1" controls-position="right" style="width: 100px" /></template>
                </el-table-column>
                <el-table-column label="奖励类型" width="150">
                    <template #default="{ row }">
                        <el-select v-model="row.reward_type" size="small">
                            <el-option label="抽奖次数" :value="1" />
                            <el-option label="藏品" :value="2" />
                            <el-option label="优先购资格" :value="3" />
                        </el-select>
                    </template>
                </el-table-column>
                <el-table-column label="数量/次数" width="120">
                    <template #default="{ row }"><el-input-number v-model="row.reward_num" size="small" :min="1" controls-position="right" style="width: 100px" /></template>
                </el-table-column>
                <el-table-column label="奖励藏品(类型=藏品)" width="200">
                    <template #default="{ row }">
                        <el-select v-if="row.reward_type === 2" v-model="row.collection_id" size="small" filterable remote :remote-method="searchCollection" :loading="colLoading">
                            <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                        </el-select>
                        <span v-else>-</span>
                    </template>
                </el-table-column>
                <el-table-column label="优先购目标藏品(类型=资格)" width="200">
                    <template #default="{ row }">
                        <el-select v-if="row.reward_type === 3" v-model="row.pre_collection_id" size="small" filterable remote :remote-method="searchCollection" :loading="colLoading">
                            <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                        </el-select>
                        <span v-else>-</span>
                    </template>
                </el-table-column>
                <el-table-column label="活动场次" width="170">
                    <template #default="{ row }">
                        <el-select v-model="row.activity_id" size="small" clearable placeholder="常驻默认场">
                            <el-option label="常驻默认场" :value="0" />
                            <el-option v-for="ses in sessionOptions" :key="ses.id" :label="ses.title + '（' + ses.state_text + '）'" :value="ses.id" />
                        </el-select>
                    </template>
                </el-table-column>
                <el-table-column label="操作" width="70" align="center">
                    <template #default="{ $index }"><el-button size="small" type="danger" text @click="rules.splice($index, 1)">删除</el-button></template>
                </el-table-column>
            </el-table>
            <div style="margin-top: 10px">
                <el-button size="small" @click="rules.push({ day_num: 7, reward_type: 1, reward_num: 1, collection_id: 0, pre_collection_id: 0, activity_id: 0 })">添加阶梯</el-button>
            </div>
            <template #footer>
                <el-button @click="rulesVisible = false">取消</el-button>
                <el-button v-blur type="primary" :loading="rulesSaving" @click="saveRules">保存阶梯</el-button>
            </template>
        </el-dialog>

        <!-- 手动补签弹窗 -->
        <el-dialog v-model="repairVisible" title="手动补签" width="420px">
            <el-form label-width="110px">
                <el-form-item label="用户ID">
                    <el-input-number v-model="repairForm.user_id" :min="1" style="width: 100%" />
                </el-form-item>
                <el-form-item label="补签日期">
                    <el-date-picker v-model="repairForm.date" type="date" value-format="YYYY-MM-DD" :disabled-date="(d: Date) => d.getTime() > Date.now()" style="width: 100%" />
                </el-form-item>
                <el-form-item label="连续签到天数">
                    <el-input-number v-model="repairForm.days" :min="1" :max="365" style="width: 100%" />
                    <span class="repair-tip">用于命中阶梯奖励</span>
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="repairVisible = false">取消</el-button>
                <el-button v-blur type="primary" :loading="repairSaving" @click="doRepair">补签</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, reactive, ref, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/sign'
import PopupForm from './popupForm.vue'
import FormItem from '/@/components/formItem/index.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import createAxios from '/@/utils/axios'

defineOptions({
    name: 'nft/sign',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')

const configVisible = ref(false)
const configSaving = ref(false)
const config = reactive({
    base_score: 5,
    day7_bonus: 20,
    day30_bonus: 100,
    repair_limit: 0,
})

const saveConfig = () => {
    configSaving.value = true
    baTable.api
        .postData('config', { ...config })
        .then(() => {
            configVisible.value = false
        })
        .finally(() => {
            configSaving.value = false
        })
}

// ---- 阶梯规则 ----
const sessionOptions = ref<any[]>([])
const loadSessionOptions = () => {
    createAxios({ url: '/admin/nft.Session/options', method: 'get', params: { type: 2 } }).then((res: any) => {
        sessionOptions.value = res.data.list || []
    })
}
const rulesVisible = ref(false)
const rulesSaving = ref(false)
const rules = ref<any[]>([])
const collectionOptions = ref<any[]>([])
const colLoading = ref(false)

const searchCollection = (query: string) => {
    colLoading.value = true
    createAxios({ url: '/admin/nft.Collection/index', method: 'get', params: { page: 1, limit: 20, keyword: query } })
        .then((res) => {
            collectionOptions.value = res.data.list || []
        })
        .finally(() => {
            colLoading.value = false
        })
}

const openRules = () => {
    loadSessionOptions()
    createAxios({ url: url + 'rules', method: 'get' }).then((res) => {
        rules.value = (res.data.list || []).map((r: any) => ({ ...r, activity_id: r.activity_id || 0 }))
        rulesVisible.value = true
    })
}

const saveRules = () => {
    rulesSaving.value = true
    baTable.api
        .postData('rules', { rules: rules.value })
        .then(() => {
            rulesVisible.value = false
        })
        .finally(() => {
            rulesSaving.value = false
        })
}

// ---- 手动补签 ----
const repairVisible = ref(false)
const repairSaving = ref(false)
const repairForm = reactive({ user_id: 1, date: '', days: 1 })

const doRepair = () => {
    repairSaving.value = true
    baTable.api
        .postData('repair', { ...repairForm })
        .then(() => {
            repairVisible.value = false
            baTable.getData()
        })
        .finally(() => {
            repairSaving.value = false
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
                prop: 'days',
                label: '连续天数',
                align: 'center'
            },
            {
                prop: 'score',
                label: '奖励积分',
                align: 'center'
            },
            {
                prop: 'reward',
                label: '奖励快照',
                align: 'center',
                showOverflowTooltip: true
            },
            {
                prop: 'is_repair',
                label: '补签',
                align: 'center',
                render: 'tag',
                custom: { 1: 'warning' },
                replaceValue: { 0: '正常', 1: '补签' },
                operator: '=',
                width: 90
            },
            {
                prop: 'createtime',
                label: '签到时间',
                align: 'center',
                render: 'datetime',
                operator: 'RANGE',
                sortable: 'custom',
                width: 160
            },
            {
                label: '操作',
                align: 'center',
                width: '100',
                render: 'buttons',
                buttons: [],
                operator: false
            }
        ],
        dblClickNotEditColumn: [undefined]
    },
    {
        defaultItems: {
            days: 1,
            score: 0
        }
    }
)

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()

    createAxios({ url: url + 'config', method: 'get' }).then((res: any) => {
        if (res.data && res.data.row) {
            Object.assign(config, res.data.row)
        }
    })
    searchCollection('')
})
</script>

<style scoped lang="scss">
.nft-toolbar {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
    .toolbar-tip {
        font-size: 12px;
        color: var(--el-text-color-secondary);
    }
}
.repair-tip {
    margin-left: 8px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
</style>
