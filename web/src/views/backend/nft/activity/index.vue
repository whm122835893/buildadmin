<template>
    <div class="default-main activity-center">
        <el-alert title="统一管理四类活动的开启/关闭：邀请有礼、每日签到、新人注册礼为系统唯一活动；抽奖转盘可创建多场次（在「抽奖转盘」维护）。" type="info" show-icon :closable="false" class="activity-alert" />

        <el-card shadow="never" class="mod-switch-card">
            <span class="mod-label">模块总开关（关闭后 C 端该模块整体隐藏，各场次配置保留）：</span>
            <span v-for="m in mods" :key="m.name" class="mod-item">
                <el-switch :model-value="m.value === 1" @change="(v: any) => onModToggle(m, v)" />
                <span class="mod-name">{{ m.title }}</span>
            </span>
        </el-card>

        <el-row :gutter="16">
            <el-col :span="8" v-for="item in singleList" :key="item.type">
                <el-card shadow="hover" class="activity-card">
                    <div class="card-head">
                        <span class="card-name">{{ item.name }}</span>
                        <el-switch :model-value="item.status === 1" @change="(v: any) => onToggle(item, v)" />
                    </div>
                    <div class="card-status">
                        <el-tag :type="item.status === 1 ? 'success' : 'info'" size="small">{{ item.status === 1 ? '进行中' : '已关闭' }}</el-tag>
                    </div>
                    <div class="card-extra">{{ item.extra }}</div>
                </el-card>
            </el-col>
        </el-row>

        <el-divider content-position="left">抽奖转盘场次</el-divider>

        <el-table :data="wheelList" border stripe>
            <el-table-column prop="id" label="场次ID" width="90" align="center" />
            <el-table-column prop="name" label="活动名称" min-width="180" />
            <el-table-column label="活动时间" align="center" width="320">
                <template #default="{ row }">
                    {{ formatTime(row.start_time) }} ~ {{ formatTime(row.end_time) || '长期' }}
                </template>
            </el-table-column>
            <el-table-column label="状态" align="center" width="120">
                <template #default="{ row }">
                    <el-tag :type="row.status === 1 ? 'success' : 'info'" size="small">{{ row.status === 1 ? '已开启' : '已关闭' }}</el-tag>
                </template>
            </el-table-column>
            <el-table-column label="操作" align="center" width="110">
                <template #default="{ row }">
                    <el-switch :model-value="row.status === 1" @change="(v: any) => onToggle(row, v)" />
                </template>
            </el-table-column>
        </el-table>
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref, computed } from 'vue'
import { getActivityList, toggleActivity } from '/@/api/backend/nft/activity'
import { modToggle } from '/@/api/backend/nft/activity'
import { ElMessageBox } from 'element-plus'

defineOptions({
    name: 'nft/activity',
})

const formatTime = (ts: number | null | undefined) => {
    if (!ts) return ''
    const d = new Date(ts * 1000)
    const p = (n: number) => String(n).padStart(2, '0')
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`
}
const list = ref<any[]>([])
const mods = ref<any[]>([])

const singleList = computed(() => list.value.filter((i) => i.single === 1))
const wheelList = computed(() => list.value.filter((i) => i.single === 0))

const load = () => {
    getActivityList().then((res) => {
        list.value = res.data.list || []
        mods.value = res.data.mods || []
    })
}

const onModToggle = (m: any, val: boolean) => {
    const doIt = () => {
        modToggle(m.name).then(() => {
            load()
        })
    }
    if (!val) {
        ElMessageBox.confirm(`确定关闭「${m.title}」模块吗？关闭后 C 端该模块整体隐藏，各场次配置保留。`, '关闭模块', { type: 'warning' }).then(doIt)
    } else {
        doIt()
    }
}

const onToggle = (row: any, val: boolean) => {
    const status = val ? 1 : 0
    const doIt = () => {
        toggleActivity(row.type, status, row.id || 0).then(() => {
            load()
        })
    }
    if (status === 0) {
        ElMessageBox.confirm(`确定关闭「${row.name}」吗？关闭后用户端不可参与。`, '关闭活动', { type: 'warning' }).then(doIt)
    } else {
        doIt()
    }
}

onMounted(load)
</script>

<style scoped lang="scss">
.activity-alert {
    margin-bottom: 16px;
}
.mod-switch-card {
    margin-bottom: 16px;
    :deep(.el-card__body) {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 18px;
        padding: 14px 20px;
    }
    .mod-label {
        font-size: 13px;
        color: var(--el-text-color-secondary);
    }
    .mod-item {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        .mod-name {
            font-size: 14px;
        }
    }
}
.activity-card {
    margin-bottom: 16px;
    .card-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        .card-name {
            font-size: 15px;
            font-weight: 600;
        }
    }
    .card-status {
        margin: 10px 0 6px;
    }
    .card-extra {
        font-size: 12px;
        color: var(--el-text-color-secondary);
    }
}
</style>
