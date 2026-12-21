<template>
    <div class="default-main cleanup-center">
        <el-alert title="数据清理为硬删除（清空整表，不可恢复），执行前请确认已做好备份。仅超级管理员可访问。" type="warning" show-icon :closable="false" class="cleanup-alert" />

        <el-row :gutter="16">
            <el-col :xs="24" :md="12" v-for="group in groups" :key="group.key">
                <el-card shadow="hover" class="cleanup-card">
                    <template #header>
                        <div class="card-head">
                            <span class="card-title">{{ group.title }}</span>
                            <div>
                                <span class="card-total">共 {{ group.total }} 条</span>
                                <el-button type="danger" size="small" plain :disabled="group.total <= 0" @click="onClean(group)">清空该分组</el-button>
                            </div>
                        </div>
                    </template>
                    <el-table :data="group.tables" size="small" border stripe>
                        <el-table-column prop="name" label="数据表" min-width="220" />
                        <el-table-column prop="count" label="行数" width="110" align="center" />
                    </el-table>
                </el-card>
            </el-col>
        </el-row>

        <!-- 4 步确认弹窗：清空词 → 管理员密码 → 短信验证码 → 二次确认 -->
        <el-dialog v-model="dialogVisible" title="高危操作确认（四步校验）" width="520px" destroy-on-close>
            <el-alert
                v-if="currentGroup"
                type="error"
                :closable="false"
                class="mb15"
                :title="`即将清空分组「${currentGroup.title}」下 ${currentGroup.tables.length} 张表的全部数据（共 ${currentGroup.total} 条）`"
                description="硬删除不可恢复！执行前将自动生成备份编号并登记各表行数快照，供审计追溯。"
                show-icon
            />
            <el-form label-width="110px">
                <el-form-item label="① 清空确认">
                    <el-input v-model="form.confirm" placeholder="请输入「清空」二字" maxlength="4" />
                </el-form-item>
                <el-form-item label="② 管理员密码">
                    <el-input v-model="form.password" type="password" show-password placeholder="当前登录管理员密码" />
                </el-form-item>
                <el-form-item label="③ 短信验证码">
                    <div class="sms-row">
                        <el-input v-model="form.sms_code" placeholder="5 分钟内有效" maxlength="6" />
                        <el-button :disabled="smsCountdown > 0" :loading="sending" @click="onSendCode">
                            {{ smsCountdown > 0 ? smsCountdown + 's' : '获取验证码' }}
                        </el-button>
                    </div>
                </el-form-item>
                <el-form-item label="④ 二次确认">
                    <el-input v-model="form.double_confirm" placeholder="请输入「确认清空」四字" maxlength="8" />
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="dialogVisible = false">取消</el-button>
                <el-button type="danger" :loading="submitting" @click="onConfirmClean">确认执行清空</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { getCleanupStats, cleanGroup, sendCleanupCode } from '/@/api/backend/nft/cleanup'
import { ElMessage } from 'element-plus'

defineOptions({
    name: 'nft/cleanup',
})

const groups = ref<any[]>([])
const dialogVisible = ref(false)
const sending = ref(false)
const submitting = ref(false)
const smsCountdown = ref(0)
const currentGroup = ref<any>(null)
const form = reactive({
    confirm: '',
    password: '',
    sms_code: '',
    double_confirm: '',
})

const load = () => {
    getCleanupStats().then((res) => {
        groups.value = res.data.groups || []
    })
}

const onClean = (group: any) => {
    currentGroup.value = group
    form.confirm = ''
    form.password = ''
    form.sms_code = ''
    form.double_confirm = ''
    dialogVisible.value = true
}

// 发送验证码（4 步确认第 3 步，5 分钟有效，60s 防重发倒计时）
const onSendCode = () => {
    if (smsCountdown.value > 0) return
    sending.value = true
    sendCleanupCode()
        .then((res: any) => {
            ElMessage.success('验证码已生成（5 分钟内有效）：' + (res.data?.code || ''))
            smsCountdown.value = 60
            const timer = setInterval(() => {
                smsCountdown.value--
                if (smsCountdown.value <= 0) clearInterval(timer)
            }, 1000)
        })
        .finally(() => {
            sending.value = false
        })
}

const onConfirmClean = () => {
    if (!currentGroup.value) return
    submitting.value = true
    cleanGroup(currentGroup.value.key, form.confirm, form.password, form.sms_code, form.double_confirm)
        .then((res: any) => {
            dialogVisible.value = false
            ElMessage.success('清理完成，备份编号 ' + (res.data?.backup_no || '-') + '（各表行数快照已登记，可审计追溯）')
            load()
        })
        .finally(() => {
            submitting.value = false
        })
}

onMounted(load)
</script>

<style scoped lang="scss">
.cleanup-alert {
    margin-bottom: 16px;
}
.sms-row {
    display: flex;
    gap: 10px;
    width: 100%;
}
.cleanup-card {
    margin-bottom: 16px;
    .card-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        .card-title {
            font-size: 15px;
            font-weight: 600;
        }
        .card-total {
            font-size: 12px;
            color: var(--el-text-color-secondary);
            margin-right: 10px;
        }
    }
}
</style>
