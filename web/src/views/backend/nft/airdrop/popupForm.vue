<template>
    <!-- 对话框表单 -->
    <el-dialog
        class="ba-operate-dialog"
        :close-on-click-modal="false"
        :model-value="['Add', 'Edit'].includes(baTable.form.operate!)"
        @close="baTable.toggleForm"
    >
        <template #header>
            <div class="title" v-drag="['.ba-operate-dialog', '.el-dialog__header']" v-zoom="'.ba-operate-dialog'">
                {{ baTable.form.operate ? t(baTable.form.operate) : '' }}
            </div>
        </template>
        <el-scrollbar v-loading="baTable.form.loading" class="ba-table-form-scrollbar">
            <div
                class="ba-operate-form"
                :class="'ba-' + baTable.form.operate + '-form'"
                :style="config.layout.shrink ? '' : 'width: calc(100% - ' + baTable.form.labelWidth! / 2 + 'px)'"
            >
                <el-form
                    v-if="!baTable.form.loading"
                    ref="formRef"
                    @keyup.enter="baTable.onSubmit(formRef)"
                    :model="baTable.form.items"
                    :label-position="config.layout.shrink ? 'top' : 'right'"
                    :label-width="baTable.form.labelWidth + 'px'"
                    :rules="rules"
                >
                    <FormItem
                        :label="'活动标题'"
                        type="string"
                        v-model="baTable.form.items!.title"
                        prop="title"
                    />
                    <FormItem
                        :label="'发放对象'"
                        type="radio"
                        v-model="baTable.form.items!.target_type"
                        prop="target_type"
                        :input-attr="{ content: { '1': '藏品', '2': '盲盒（发开盒资格）' } }"
                    />
                    <FormItem
                        v-if="String(baTable.form.items!.target_type ?? 1) !== '2'"
                        :label="'空投藏品'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.collection_id"
                        prop="collection_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/nft.Collection/index' }"
                    />
                    <FormItem
                        v-else
                        :label="'目标盲盒'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.blindbox_id"
                        prop="blindbox_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/nft.Blindbox/index' }"
                    />
                    <el-alert
                        v-if="String(baTable.form.items!.target_type ?? 1) === '2'"
                        title="盲盒任务发放的是开盒资格：用户到账后可开启该盲盒（按奖池概率产出藏品）；撤销后资格回收、盲盒可投量即时回补，可再次执行补发差额"
                        type="info"
                        show-icon
                        :closable="false"
                        class="target-tip"
                    />
                    <FormItem
                        :label="'空投总量'"
                        type="number"
                        v-model="baTable.form.items!.total_count"
                        prop="total_count"
                    />
                    <FormItem
                        :label="'定向规则'"
                        type="select"
                        v-model="baTable.form.items!.rule_type"
                        prop="rule_type"
                        :input-attr="{ content: {
                            '1': '指定用户（输入用户 ID）',
                            '2': '全部用户',
                            '3': '按邀请数（邀请 ≥ N 人）',
                            '4': '持有指定藏品（持有 N 份投 N 份）',
                            '5': '持仓门槛（持仓 ≥ N 份）',
                            '6': '白名单（用户 ID / 手机号）',
                            '7': '按消费金额（累计实付 ≥ N 元）',
                            '8': '老用户（注册早于指定日期）',
                            '9': '随机抽样（全体用户随机抽 N 人）',
                            '10': '按用户标签（含指定标签）',
                            '11': '邀请排行（邀请数 Top N）',
                            '13': '按名单（名单管理快照）',
                            '14': '按持仓编号尾号（尾号筛选，模式可选）',
                            '0': '旧版条件类型（兼容存量任务）'
                        } }"
                    />
                    <!-- 规则参数：随规则类型动态切换 -->
                    <FormItem
                        v-if="String(baTable.form.items!.rule_type) === '1' || String(baTable.form.items!.rule_type) === '6'"
                        :label="'规则参数'"
                        type="textarea"
                        v-model="baTable.form.items!.rule_value"
                        prop="rule_value"
                        :input-attr="{ rows: 4, placeholder: '用户 ID 或手机号，每行一个 / 逗号分隔' }"
                    />
                    <FormItem
                        v-else-if="String(baTable.form.items!.rule_type) === '4'"
                        :label="'指定藏品'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.rule_value"
                        prop="rule_value"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/nft.Collection/index' }"
                    />
                    <FormItem
                        v-else-if="String(baTable.form.items!.rule_type) === '13'"
                        :label="'选择名单'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.rule_value"
                        prop="rule_value"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/nft.Roster/options' }"
                    />
                    <!-- 规则 14：按持仓编号尾号（藏品 / 尾号 / 模式 三参数组合，rule_value 存 JSON） -->
                    <template v-else-if="String(baTable.form.items!.rule_type) === '14'">
                        <FormItem
                            :label="'凭证藏品'"
                            type="remoteSelect"
                            v-model="rule14Col"
                            prop="rule_value"
                            :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/nft.Collection/index' }"
                        />
                        <el-form-item label="编号尾号">
                            <el-select v-model="rule14Tail" style="width: 100%">
                                <el-option label="不限（该藏品全部有效持仓）" :value="-1" />
                                <el-option v-for="n in 10" :key="n - 1" :label="'尾号 ' + (n - 1)" :value="n - 1" />
                            </el-select>
                        </el-form-item>
                        <el-form-item label="发放模式">
                            <el-select v-model="rule14Mode" style="width: 100%">
                                <el-option label="每人 1 份（命中用户各投 1 份）" :value="1" />
                                <el-option label="1:1 按尾号持仓（持有几份尾号藏品投几份）" :value="2" />
                            </el-select>
                            <div class="rule14-tip">按启用用户的有效持仓实时圈人；保存时校验空投总量 ≥ 命中{{ rule14Mode == 2 ? '持仓份数' : '人数' }}</div>
                        </el-form-item>
                    </template>
                    <FormItem
                        v-else-if="String(baTable.form.items!.rule_type) === '8'"
                        :label="'规则参数'"
                        type="date"
                        v-model="baTable.form.items!.rule_value"
                        prop="rule_value"
                    />
                    <FormItem
                        v-else-if="['0'].includes(String(baTable.form.items!.rule_type))"
                        :label="'旧版条件类型'"
                        type="select"
                        v-model="baTable.form.items!.condition_type"
                        prop="condition_type"
                        :input-attr="{ content: { 'all': '全部用户', 'new_user': '新用户', 'vip': 'VIP用户', 'specified': '指定用户' } }"
                    />
                    <FormItem
                        v-else-if="['3', '5', '7', '9', '11'].includes(String(baTable.form.items!.rule_type))"
                        :label="'规则参数'"
                        type="number"
                        v-model="baTable.form.items!.rule_value"
                        prop="rule_value"
                        :input-attr="{
                            min: 0,
                            placeholder: ruleValuePlaceholder
                        }"
                    />
                    <FormItem
                        v-if="String(baTable.form.items!.rule_type) === '10'"
                        :label="'规则参数'"
                        type="string"
                        v-model="baTable.form.items!.rule_value"
                        prop="rule_value"
                        :input-attr="{ placeholder: '用户标签关键字' }"
                    />
                    <el-alert
                        v-if="String(baTable.form.items!.rule_type) === '4'"
                        title="凭证空投：按执行时点持有该藏品份数发放，持有 N 份投 N 份（受空投总量与库存封顶）"
                        type="info"
                        show-icon
                        :closable="false"
                        class="target-tip"
                    />
                    <el-alert
                        v-if="String(baTable.form.items!.rule_type) === '13'"
                        title="按名单发放：引用名单管理中已生成的快照名单（生成即冻结），执行后名单标记为已引用、不可删除"
                        type="info"
                        show-icon
                        :closable="false"
                        class="target-tip"
                    />
                    <el-alert
                        v-if="String(baTable.form.items!.rule_type) === '14'"
                        title="尾号空投：按持仓编号（token_id）末位匹配圈人，支持「每人 1 份」或「按尾号持仓 1:1 展开」两种模式"
                        type="info"
                        show-icon
                        :closable="false"
                        class="target-tip"
                    />
                    <FormItem
                        :label="'重复拥有策略'"
                        type="select"
                        v-model="baTable.form.items!.duplicate_policy"
                        prop="duplicate_policy"
                        :input-attr="{ content: { 'skip': '跳过已拥有（已持有该藏品的用户不重复发放）', 'overlay': '允许叠加（已持有也可再次发放）' } }"
                    />
                    <FormItem
                        :label="'到账方式'"
                        type="select"
                        v-model="baTable.form.items!.claim_mode"
                        prop="claim_mode"
                        :input-attr="{ content: { '0': '直接到账', '1': '需用户领取' } }"
                    />
                    <FormItem
                        :label="'定时发放'"
                        type="datetime"
                        v-model="baTable.form.items!.plan_time"
                        prop="plan_time"
                    />
                    <FormItem
                        :label="'开始时间'"
                        type="datetime"
                        v-model="baTable.form.items!.start_time"
                        prop="start_time"
                    />
                    <FormItem
                        :label="'结束时间'"
                        type="datetime"
                        v-model="baTable.form.items!.end_time"
                        prop="end_time"
                    />
                    <FormItem
                        :label="'描述'"
                        type="textarea"
                        v-model="baTable.form.items!.description"
                        prop="description"
                    />
                    <FormItem
                        :label="'状态'"
                        type="radio"
                        v-model="baTable.form.items!.status"
                        prop="status"
                        :input-attr="{ content: { 'normal': '正常', 'hidden': '隐藏' } }"
                    />
                </el-form>
            </div>
        </el-scrollbar>
        <template #footer>
            <div :style="'width: calc(100% - ' + baTable.form.labelWidth! / 1.8 + 'px)'">
                <el-button @click="baTable.toggleForm('')">{{ t('Cancel') }}</el-button>
                <el-button v-blur :loading="baTable.form.submitLoading" @click="baTable.onSubmit(formRef)" type="primary">
                    {{ baTable.form.operateIds && baTable.form.operateIds.length > 1 ? t('Save and edit next item') : t('Save') }}
                </el-button>
            </div>
        </template>
    </el-dialog>
</template>

<script setup lang="ts">
import { reactive, computed, inject, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import type baTableClass from '/@/utils/baTable'
import FormItem from '/@/components/formItem/index.vue'
import type { FormItemRule } from 'element-plus'
import { buildValidatorData } from '/@/utils/validate'
import { useConfig } from '/@/stores/config'

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const { t } = useI18n()

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    title: [buildValidatorData({ name: 'required', title: '活动标题' })],
})

// 规则 14（按持仓编号尾号）：rule_value 存 JSON {col, tail, mode}，三参数经计算属性双向映射
const unescapeHtml = (s: string) =>
    s.replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&')
const parseRule14 = (): { col: number; tail: number; mode: number } => {
    const raw = String(baTable.form.items?.rule_value ?? '')
    for (const candidate of [raw, unescapeHtml(raw)]) {
        try {
            const c = JSON.parse(candidate)
            return { col: Number(c.col) || 0, tail: c.tail === undefined || c.tail === null ? -1 : Number(c.tail), mode: Number(c.mode) || 1 }
        } catch {
            // 尝试下一个候选（落库为单层实体转义，编辑回显需先还原再解析）
        }
    }
    return { col: 0, tail: -1, mode: 1 }
}
const writeRule14 = (patch: Partial<{ col: number; tail: number; mode: number }>) => {
    const cur = parseRule14()
    if (baTable.form.items) {
        baTable.form.items.rule_value = JSON.stringify({ ...cur, ...patch })
    }
}
const rule14Col = computed({
    get: () => parseRule14().col,
    set: (v: any) => writeRule14({ col: Number(v) || 0 }),
})
const rule14Tail = computed({
    get: () => parseRule14().tail,
    set: (v: any) => writeRule14({ tail: Number(v) }),
})
const rule14Mode = computed({
    get: () => parseRule14().mode,
    set: (v: any) => writeRule14({ mode: Number(v) }),
})

// 规则参数占位提示（随规则类型切换）
const ruleValuePlaceholder = computed(() => {
    const t = String(baTable.form.items?.rule_type ?? '')
    const map: Record<string, string> = {
        '3': '邀请人数门槛 N（填 1 = 所有邀请过好友的用户）',
        '5': '持仓份数门槛 N',
        '7': '累计实付金额 N（元）',
        '9': '随机抽取人数 N',
        '11': '邀请排行 Top N'
    }
    return map[t] || ''
})
</script>

<style scoped lang="scss">
.target-tip {
    margin-bottom: 18px;
}
.rule14-tip {
    font-size: 12px;
    color: var(--el-text-color-secondary);
    line-height: 1.6;
    margin-top: 4px;
    width: 100%;
}
</style>
