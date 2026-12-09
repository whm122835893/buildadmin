<template>
    <div class="default-main ba-table-box">
        <el-alert
            class="ba-table-alert"
            title="按条件圈人生成快照名单（生成即冻结，不可修改；换条件请重新生成），供空投「按名单」规则与白名单导入使用"
            type="info"
            show-icon
            :closable="false"
        />

        <!-- 表格顶部菜单 -->
        <TableHeader :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']">
            <el-button v-blur class="btns-ml-12" type="primary" @click="openCreate">
                <Icon name="fa fa-plus" />
                <span class="table-header-operate-text">生成名单</span>
            </el-button>
        </TableHeader>

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 生成名单弹窗 -->
        <el-dialog v-model="formVisible" title="生成名单" width="620px" destroy-on-close>
            <el-form label-width="130px">
                <el-form-item label="名单名称" required>
                    <el-input v-model="form.name" placeholder="如：10-31 15:00 前签到用户" maxlength="100" />
                </el-form-item>
                <el-form-item label="圈人条件" required>
                    <el-select v-model="form.cond_type" style="width: 100%" @change="onTypeChange">
                        <el-option v-for="(label, k) in COND_TYPES" :key="k" :label="label" :value="Number(k)" />
                    </el-select>
                </el-form-item>

                <!-- 条件 1：按签到 -->
                <template v-if="form.cond_type === 1">
                    <el-form-item label="统计区间">
                        <div class="range-row">
                            <el-date-picker v-model="form.params.start" type="datetime" placeholder="开始（留空不限起点）" format="YYYY-MM-DD HH:mm" value-format="YYYY-MM-DD HH:mm" />
                            <span class="sep">至</span>
                            <el-date-picker v-model="form.params.end" type="datetime" placeholder="截止（必填）" format="YYYY-MM-DD HH:mm" value-format="YYYY-MM-DD HH:mm" />
                        </div>
                    </el-form-item>
                    <el-form-item label="天数口径">
                        <div class="range-row">
                            <el-select v-model="form.params.daytype" style="width: 130px">
                                <el-option label="累计签到" value="cum" />
                                <el-option label="连续签到" value="con" />
                            </el-select>
                            <el-select v-model="form.params.dcmp" style="width: 90px">
                                <el-option label="≥" value="ge" />
                                <el-option label="=" value="eq" />
                                <el-option label="≤" value="le" />
                            </el-select>
                            <el-input-number v-model="form.params.days" :min="0" placeholder="天数" style="flex: 1" />
                        </div>
                        <div class="param-tip">天（累计按签到日期去重，连续按截止时点往前的不间断天数，留 0 = 不限）</div>
                    </el-form-item>
                </template>

                <!-- 条件 2：持仓指定藏品 -->
                <template v-if="form.cond_type === 2">
                    <el-form-item label="指定藏品" required>
                        <el-select v-model="form.params.collection_id" filterable remote :remote-method="searchCollections" placeholder="搜索藏品名称" style="width: 100%">
                            <el-option v-for="c in collectionOptions" :key="c.id" :label="'#' + c.id + ' ' + c.name" :value="c.id" />
                        </el-select>
                    </el-form-item>
                    <el-form-item label="持仓快照区间">
                        <div class="range-row">
                            <el-date-picker v-model="form.params.cut_start" type="datetime" placeholder="开始（留空不限起点）" format="YYYY-MM-DD HH:mm" value-format="YYYY-MM-DD HH:mm" />
                            <span class="sep">至</span>
                            <el-date-picker v-model="form.params.cut_end" type="datetime" placeholder="截止（留空 = 当前持仓）" format="YYYY-MM-DD HH:mm" value-format="YYYY-MM-DD HH:mm" />
                        </div>
                    </el-form-item>
                    <el-form-item label="持有数量">
                        <div class="range-row">
                            <el-select v-model="form.params.cmp" style="width: 90px">
                                <el-option label="≥" value="ge" />
                                <el-option label="=" value="eq" />
                                <el-option label="≤" value="le" />
                            </el-select>
                            <el-input-number v-model="form.params.hcount" :min="1" style="flex: 1" />
                        </div>
                        <div class="param-tip">份（选 = 为精确匹配，如 = 2 表示恰好持有 2 份）</div>
                    </el-form-item>
                </template>

                <!-- 条件 3：注册用户 -->
                <template v-if="form.cond_type === 3">
                    <el-form-item label="注册时间区间">
                        <div class="range-row">
                            <el-date-picker v-model="form.params.reg_start" type="datetime" placeholder="开始（留空不限）" format="YYYY-MM-DD HH:mm" value-format="YYYY-MM-DD HH:mm" />
                            <span class="sep">至</span>
                            <el-date-picker v-model="form.params.reg_end" type="datetime" placeholder="截止（留空不限）" format="YYYY-MM-DD HH:mm" value-format="YYYY-MM-DD HH:mm" />
                        </div>
                        <div class="param-tip">两端留空 = 全部注册用户</div>
                    </el-form-item>
                </template>

                <!-- 条件 4：邀请好友 -->
                <template v-if="form.cond_type === 4">
                    <el-form-item label="邀请数门槛">
                        <el-input-number v-model="form.params.invite_num" :min="1" style="width: 100%" />
                        <div class="param-tip">填 1 = 所有邀请过好友的用户</div>
                    </el-form-item>
                    <el-form-item label="邀请统计区间">
                        <div class="range-row">
                            <el-date-picker v-model="form.params.inv_start" type="datetime" placeholder="开始（留空不限起点）" format="YYYY-MM-DD HH:mm" value-format="YYYY-MM-DD HH:mm" />
                            <span class="sep">至</span>
                            <el-date-picker v-model="form.params.inv_end" type="datetime" placeholder="截止（留空 = 执行时点）" format="YYYY-MM-DD HH:mm" value-format="YYYY-MM-DD HH:mm" />
                        </div>
                    </el-form-item>
                </template>

                <!-- 条件 5：手动导入 -->
                <template v-if="form.cond_type === 5">
                    <el-form-item label="用户列表" required>
                        <el-input v-model="form.params.list" type="textarea" :rows="5" placeholder="用户 ID / 手机号，每行一个" />
                    </el-form-item>
                </template>

                <!-- 条件 6：按手机号尾号 -->
                <template v-if="form.cond_type === 6">
                    <el-form-item label="尾号位数">
                        <el-select v-model="form.params.mdigits" style="width: 180px">
                            <el-option label="末 1 位" :value="1" />
                            <el-option label="末 2 位" :value="2" />
                        </el-select>
                    </el-form-item>
                    <el-form-item label="尾号列表" required>
                        <el-input v-model="form.params.mtails" type="textarea" :rows="3" :placeholder="form.params.mdigits === 2 ? '两位尾号，逗号 / 换行分隔，如：66、88、18' : '一位尾号，逗号 / 换行分隔，如：8、6'" />
                        <div class="param-tip">仅保留与位数一致的纯数字尾号；按启用用户手机号实时圈人</div>
                    </el-form-item>
                </template>

                <div class="estimate-line">{{ estimateText || '调整条件后自动预览命中人数' }}</div>
                <div class="frozen-tip">生成后名单即冻结：人数、明细不再随数据变化；需要调整条件请重新生成一份。</div>
            </el-form>
            <template #footer>
                <el-button @click="formVisible = false">取消</el-button>
                <el-button type="primary" :loading="creating" @click="onCreate">生成名单</el-button>
            </template>
        </el-dialog>

        <!-- 名单明细抽屉 -->
        <el-drawer v-model="usersVisible" :title="usersTitle" size="520px">
            <div class="users-cond">{{ usersCond }}</div>
            <el-table :data="usersList" v-loading="usersLoading" size="small" border stripe>
                <el-table-column prop="id" label="ID" width="70" align="center" />
                <el-table-column prop="nickname" label="昵称" min-width="120" />
                <el-table-column prop="mobile" label="手机号" width="130" align="center" />
                <el-table-column label="注册时间" width="160" align="center">
                    <template #default="{ row }">{{ timeFormat(row.create_time) }}</template>
                </el-table-column>
            </el-table>
            <el-pagination
                v-model:current-page="usersPage"
                :page-size="20"
                :total="usersTotal"
                layout="total, prev, pager, next"
                class="mt15"
                @current-change="loadUsers"
            />
        </el-drawer>
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, reactive, ref, useTemplateRef, watch } from 'vue'
import { timeFormat } from '/@/utils/common'
import baTableClass from '/@/utils/baTable'
import { url, estimateRoster, createRoster, rosterUsers } from '/@/api/backend/nft/roster'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { baTableApi } from '/@/api/common'
import { ElMessage } from 'element-plus'
import createAxios from '/@/utils/axios'
import { useI18n } from 'vue-i18n'

defineOptions({
    name: 'nft/roster',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')

const COND_TYPES: Record<number, string> = { 1: '按签到', 2: '持仓指定藏品', 3: '注册用户', 4: '邀请好友', 5: '手动导入', 6: '按手机号尾号' }

const formVisible = ref(false)
const creating = ref(false)
const estimateText = ref('')
const collectionOptions = ref<any[]>([])
const defaultParams = () => ({
    start: '', end: '', daytype: 'cum', dcmp: 'ge', days: 1,
    collection_id: 0, cut_start: '', cut_end: '', cmp: 'ge', hcount: 1,
    reg_start: '', reg_end: '',
    invite_num: 1, inv_start: '', inv_end: '',
    list: '',
    mdigits: 1, mtails: '',
})
const form = reactive({
    name: '',
    cond_type: 1,
    params: defaultParams(),
})

const baTable = new baTableClass(
    new baTableApi(url),
    {
        column: [
            { prop: 'id', label: 'ID', align: 'center', operator: '=', width: 70 },
            { prop: 'name', label: '名单名称', align: 'left', operator: 'LIKE' },
            { prop: 'cond_type', label: '圈人条件', align: 'center', render: 'tag', custom: { '1': 'primary', '2': 'warning', '3': 'success', '4': 'warning', '5': 'info', '6': 'danger' }, replaceValue: { '1': '按签到', '2': '持仓指定藏品', '3': '注册用户', '4': '邀请好友', '5': '手动导入', '6': '按手机号尾号' }, operator: '=' },
            { prop: 'cond_desc', label: '条件摘要', align: 'left', showOverflowTooltip: true },
            { prop: 'user_count', label: '人数', align: 'center' },
            { prop: 'referenced', label: '引用状态', align: 'center', render: 'tag', custom: { '0': 'info', '1': 'success' }, replaceValue: { '0': '未引用', '1': '已引用' }, operator: '=' },
            { prop: 'createtime', label: '生成时间', align: 'center', render: 'datetime', operator: 'RANGE', sortable: 'custom', width: 160 },
            {
                label: '操作',
                align: 'center',
                width: '170',
                render: 'buttons',
                buttons: [
                    {
                        render: 'tipButton',
                        name: 'users',
                        icon: 'User',
                        title: '明细',
                        text: '明细',
                        type: 'primary',
                        click: (row: any) => {
                            openUsers(row)
                        }
                    },
                    {
                        render: 'confirmButton',
                        name: 'del',
                        icon: 'Delete',
                        title: '删除',
                        text: '删除',
                        type: 'danger',
                        popconfirm: { title: '确认删除该名单？被空投任务引用的名单不可删除' },
                        display: (row: any) => row.referenced == 0,
                        click: (row: any) => {
                            baTable.api.postData('del', { ids: [row.id] }).then(() => {
                                baTable.getData()
                            })
                        }
                    }
                ],
                operator: false
            }
        ],
        dblClickNotEditColumn: [undefined]
    },
    {
        // 生成即冻结：禁用内置添加/编辑，创建走自定义弹窗
        defaultItems: {}
    }
)

provide('baTable', baTable)

// 明细抽屉
const usersVisible = ref(false)
const usersLoading = ref(false)
const usersTitle = ref('')
const usersCond = ref('')
const usersList = ref<any[]>([])
const usersTotal = ref(0)
const usersPage = ref(1)
const usersId = ref(0)

const openUsers = (row: any) => {
    usersId.value = row.id
    usersTitle.value = '名单明细：' + row.name
    usersCond.value = row.cond_desc || ''
    usersPage.value = 1
    usersVisible.value = true
    loadUsers()
}
const loadUsers = () => {
    usersLoading.value = true
    rosterUsers(usersId.value, usersPage.value, 20)
        .then((res: any) => {
            usersList.value = res.data.list || []
            usersTotal.value = res.data.total || 0
        })
        .finally(() => {
            usersLoading.value = false
        })
}

// 生成弹窗
const openCreate = () => {
    form.name = ''
    form.cond_type = 1
    Object.assign(form.params, defaultParams())
    estimateText.value = ''
    formVisible.value = true
    searchCollections('')
}
const onTypeChange = () => {
    estimateText.value = ''
}
const searchCollections = (kw: string) => {
    createAxios({ url: '/admin/nft.Collection/index', method: 'get', params: { page: 1, limit: 20, keyword: kw } }).then((res: any) => {
        collectionOptions.value = res.data.list || []
    })
}

// 预览命中人数（条件变化后 800ms 防抖）
let estTimer: ReturnType<typeof setTimeout> | null = null
watch(
    () => [form.cond_type, form.params],
    () => {
        if (!formVisible.value) return
        if (estTimer) clearTimeout(estTimer)
        estTimer = setTimeout(() => {
            estimateRoster(form.cond_type, form.params)
                .then((res: any) => {
                    estimateText.value = res.data.desc ? `预览：命中 ${res.data.count} 人 · ${res.data.desc}` : ''
                })
                .catch(() => {
                    estimateText.value = ''
                })
        }, 800)
    },
    { deep: true }
)

const onCreate = () => {
    if (!form.name.trim()) {
        ElMessage.warning('请输入名单名称')
        return
    }
    creating.value = true
    createRoster(form.name.trim(), form.cond_type, form.params)
        .then((res: any) => {
            formVisible.value = false
            ElMessage.success('名单已生成（快照冻结）：命中 ' + (res.data?.count ?? 0) + ' 人')
            baTable.getData()
        })
        .finally(() => {
            creating.value = false
        })
}

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
})
</script>

<style scoped lang="scss">
.range-row {
    display: flex;
    gap: 10px;
    align-items: center;
    width: 100%;
    .sep {
        color: var(--el-text-color-secondary);
    }
}
.param-tip {
    font-size: 12px;
    color: var(--el-text-color-secondary);
    line-height: 1.6;
    margin-top: 4px;
    width: 100%;
}
.estimate-line {
    color: var(--el-color-primary);
    font-size: 13px;
    padding: 4px 0 0 130px;
}
.frozen-tip {
    font-size: 12px;
    color: var(--el-text-color-secondary);
    padding: 8px 0 0 130px;
    line-height: 1.6;
}
.users-cond {
    font-size: 13px;
    color: var(--el-text-color-secondary);
    margin-bottom: 12px;
}
</style>
