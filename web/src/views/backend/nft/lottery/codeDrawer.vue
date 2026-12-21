<template>
    <el-drawer
        :model-value="modelValue"
        @update:model-value="emit('update:modelValue', $event)"
        :title="'抽签码 - ' + (lotteryTitle || '活动#' + lotteryId)"
        size="62%"
        destroy-on-close
    >
        <div class="code-toolbar">
            <el-select v-model="querySource" placeholder="全部来源" clearable style="width: 140px" @change="loadCodes(true)">
                <el-option label="报名" :value="1" />
                <el-option label="邀请" :value="2" />
                <el-option label="后台手动" :value="3" />
            </el-select>
            <el-select v-model="queryStatus" placeholder="全部状态" clearable style="width: 140px" @change="loadCodes(true)">
                <el-option label="有效" :value="0" />
                <el-option label="已中签" :value="1" />
                <el-option label="已作废" :value="2" />
            </el-select>
            <el-input v-model="queryKeyword" placeholder="按码值精确搜索" clearable style="width: 200px" @keyup.enter="loadCodes(true)" />
            <el-button type="primary" @click="loadCodes(true)">查询</el-button>
            <div class="toolbar-right">
                <el-button @click="inviteDialogVisible = true">邀请得码</el-button>
                <el-button type="primary" @click="grantDialogVisible = true">手动发码</el-button>
            </div>
        </div>

        <el-table :data="codes" v-loading="loading" border stripe>
            <el-table-column prop="code" label="码值" width="150" align="center" />
            <el-table-column prop="user_name" label="持码用户" min-width="120" align="center" />
            <el-table-column prop="source_text" label="来源" width="100" align="center">
                <template #default="{ row }">
                    <el-tag :type="row.source === 1 ? 'primary' : row.source === 2 ? 'success' : 'warning'" size="small">
                        {{ row.source_text }}
                    </el-tag>
                </template>
            </el-table-column>
            <el-table-column prop="invite_from_user_id" label="关联用户" width="90" align="center">
                <template #default="{ row }">{{ row.invite_from_user_id > 0 ? '用户' + row.invite_from_user_id : '-' }}</template>
            </el-table-column>
            <el-table-column prop="status_text" label="状态" width="90" align="center">
                <template #default="{ row }">
                    <el-tag :type="row.status === 0 ? 'success' : row.status === 1 ? 'warning' : 'info'" size="small">
                        {{ row.status_text }}
                    </el-tag>
                </template>
            </el-table-column>
            <el-table-column prop="remark" label="备注" min-width="140" align="center" show-overflow-tooltip />
            <el-table-column label="操作" width="90" align="center">
                <template #default="{ row }">
                    <el-button v-if="row.status === 0" type="danger" size="small" link @click="onRevoke(row)">作废</el-button>
                    <span v-else>-</span>
                </template>
            </el-table-column>
        </el-table>
        <div class="pager">
            <el-pagination
                v-model:current-page="page"
                :page-size="limit"
                :total="total"
                layout="total, prev, pager, next"
                @current-change="loadCodes()"
            />
        </div>

        <!-- 手动发码 -->
        <el-dialog v-model="grantDialogVisible" title="后台手动发码" width="520px" destroy-on-close>
            <el-form label-width="100px">
                <el-form-item label="发码用户">
                    <el-select v-model="grantUserIds" multiple filterable remote :remote-method="searchUserOptions" placeholder="搜索昵称/ID" style="width: 100%">
                        <el-option v-for="u in userOptions" :key="u.id" :label="'#' + u.id + ' ' + u.nickname" :value="u.id" />
                    </el-select>
                </el-form-item>
                <el-form-item label="每人码数">
                    <el-input-number v-model="grantNum" :min="1" :max="10" />
                </el-form-item>
                <el-form-item label="备注">
                    <el-input v-model="grantRemark" placeholder="发放原因等" />
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="grantDialogVisible = false">取消</el-button>
                <el-button type="primary" :loading="grantLoading" @click="onGrant">确认发码</el-button>
            </template>
        </el-dialog>

        <!-- 邀请得码 -->
        <el-dialog v-model="inviteDialogVisible" title="邀请得码" width="520px" destroy-on-close>
            <el-form label-width="140px">
                <el-form-item label="每邀请 N 人得 1 码">
                    <el-input-number v-model="invitePer" :min="1" :max="50" />
                </el-form-item>
                <el-form-item label="单人得码上限">
                    <el-input-number v-model="inviteCap" :min="0" :max="100" />
                    <span class="form-tip">0 = 不限</span>
                </el-form-item>
                <el-form-item label="仅计活动后新用户">
                    <el-switch v-model="inviteOnlyNew" />
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="inviteDialogVisible = false">取消</el-button>
                <el-button type="primary" :loading="inviteLoading" @click="onInvite">批量发码</el-button>
            </template>
        </el-dialog>
    </el-drawer>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { lotteryCodes, grantCodes, inviteCodes, revokeCode, searchUsers } from '/@/api/backend/nft/lottery'

const props = defineProps<{
    modelValue: boolean
    lotteryId: number
    lotteryTitle?: string
}>()
const emit = defineEmits<{
    (e: 'update:modelValue', v: boolean): void
}>()

const loading = ref(false)
const codes = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const limit = 20
const querySource = ref<number | undefined>()
const queryStatus = ref<number | undefined>()
const queryKeyword = ref('')

const grantDialogVisible = ref(false)
const grantUserIds = ref<number[]>([])
const grantNum = ref(1)
const grantRemark = ref('')
const grantLoading = ref(false)
const userOptions = ref<any[]>([])

const inviteDialogVisible = ref(false)
const invitePer = ref(3)
const inviteCap = ref(5)
const inviteOnlyNew = ref(false)
const inviteLoading = ref(false)

const loadCodes = (resetPage = false) => {
    if (resetPage) page.value = 1
    loading.value = true
    lotteryCodes({
        lottery_id: props.lotteryId,
        source: querySource.value,
        status: queryStatus.value,
        keyword: queryKeyword.value || undefined,
        page: page.value,
        limit,
    })
        .then((res: any) => {
            codes.value = res.data.list
            total.value = res.data.total
        })
        .finally(() => (loading.value = false))
}

const searchUserOptions = (keyword: string) => {
    searchUsers(keyword).then((res: any) => {
        userOptions.value = res.data.list
    })
}

const onGrant = () => {
    if (!grantUserIds.value.length) {
        ElMessage.warning('请选择发码用户')
        return
    }
    grantLoading.value = true
    grantCodes({ lottery_id: props.lotteryId, user_ids: grantUserIds.value, num: grantNum.value, remark: grantRemark.value })
        .then((res: any) => {
            ElMessage.success('发码成功：共 ' + res.data.count + ' 个')
            grantDialogVisible.value = false
            grantUserIds.value = []
            grantRemark.value = ''
            loadCodes(true)
        })
        .finally(() => (grantLoading.value = false))
}

const onInvite = () => {
    inviteLoading.value = true
    inviteCodes({ lottery_id: props.lotteryId, invite_per: invitePer.value, invite_cap: inviteCap.value, only_new: inviteOnlyNew.value ? 1 : 0 })
        .then((res: any) => {
            ElMessage.success('邀请发码成功：' + res.data.issuers + ' 人共 ' + res.data.count + ' 码')
            inviteDialogVisible.value = false
            loadCodes(true)
        })
        .finally(() => (inviteLoading.value = false))
}

const onRevoke = (row: any) => {
    ElMessageBox.confirm('确定作废抽签码「' + row.code + '」吗？作废后不可参与开奖。', '作废确认', { type: 'warning' }).then(() => {
        revokeCode([row.id]).then(() => {
            ElMessage.success('已作废')
            loadCodes()
        })
    })
}

watch(
    () => props.modelValue,
    (v) => {
        if (v) {
            querySource.value = undefined
            queryStatus.value = undefined
            queryKeyword.value = ''
            loadCodes(true)
        }
    }
)
</script>

<style scoped lang="scss">
.code-toolbar {
    display: flex;
    gap: 10px;
    align-items: center;
    margin-bottom: 14px;

    .toolbar-right {
        margin-left: auto;
        display: flex;
        gap: 10px;
    }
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
</style>
