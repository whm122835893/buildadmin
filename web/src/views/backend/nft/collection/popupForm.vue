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
                        :label="'所属分类'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.category_id"
                        prop="category_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/nft.Category/index' }"
                    />
                    <FormItem
                        :label="'所属系列'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.series_id"
                        prop="series_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/nft.Series/index' }"
                    />
                    <FormItem
                        :label="'藏品名称'"
                        type="string"
                        v-model="baTable.form.items!.name"
                        prop="name"
                    />
                    <FormItem
                        :label="'藏品图片'"
                        type="image"
                        v-model="baTable.form.items!.image"
                        prop="image"
                    />
                    <FormItem
                        :label="'动画/视频'"
                        type="string"
                        v-model="baTable.form.items!.animation"
                        prop="animation"
                    />
                    <FormItem
                        :label="'短描述'"
                        type="textarea"
                        v-model="baTable.form.items!.description"
                        prop="description"
                    />
                    <FormItem
                        :label="'详情'"
                        type="editor"
                        v-model="baTable.form.items!.detail"
                        prop="detail"
                    />
                    <FormItem
                        :label="'属性'"
                        type="array"
                        v-model="baTable.form.items!.attributes"
                        prop="attributes"
                        :input-attr="{
                            tip: '填藏品的特征，左边写名称、右边写内容。比如：稀有度→史诗、颜色→金色。填完点「添加」再加下一行。',
                            keyTitle: '特征名称',
                            valueTitle: '特征内容',
                            keyPlaceholder: '如：稀有度',
                            valuePlaceholder: '如：史诗',
                        }"
                    />
                    <FormItem
                        :label="'创作者'"
                        type="string"
                        v-model="baTable.form.items!.creator"
                        prop="creator"
                    />
                    <FormItem
                        :label="'创作者地址'"
                        type="string"
                        v-model="baTable.form.items!.creator_address"
                        prop="creator_address"
                    />
                    <FormItem
                        :label="'售价'"
                        type="number"
                        v-model="baTable.form.items!.price"
                        prop="price"
                    />
                    <FormItem
                        :label="'原价'"
                        type="number"
                        v-model="baTable.form.items!.original_price"
                        prop="original_price"
                    />
                    <FormItem
                        :label="'库存'"
                        type="number"
                        v-model="baTable.form.items!.stock"
                        prop="stock"
                    />
                    <FormItem
                        :label="'每人限购'"
                        type="number"
                        v-model="baTable.form.items!.max_per_user"
                        prop="max_per_user"
                    />
                    <FormItem
                        :label="'链ID'"
                        type="number"
                        v-model="baTable.form.items!.chain_id"
                        prop="chain_id"
                    />
                    <FormItem
                        :label="'合约地址'"
                        type="string"
                        v-model="baTable.form.items!.chain_address"
                        prop="chain_address"
                    />
                    <FormItem
                        :label="'链上TokenID'"
                        type="string"
                        v-model="baTable.form.items!.token_id"
                        prop="token_id"
                    />
                    <FormItem
                        :label="'发售开始'"
                        type="datetime"
                        v-model="baTable.form.items!.start_time"
                        prop="start_time"
                    />
                    <FormItem
                        :label="'发售结束'"
                        type="datetime"
                        v-model="baTable.form.items!.end_time"
                        prop="end_time"
                    />
                    <FormItem
                        :label="'优先购开始'"
                        type="datetime"
                        v-model="baTable.form.items!.pre_sale_time"
                        prop="pre_sale_time"
                    />
                    <FormItem
                        :label="'优先购资格'"
                        type="select"
                        v-model="baTable.form.items!.pre_rule_type"
                        prop="pre_rule_type"
                        :input-attr="{ content: { '0': '不启用', '1': '持有指定藏品', '2': '白名单用户' } }"
                    />
                    <FormItem
                        v-if="Number(baTable.form.items!.pre_rule_type) === 2"
                        :label="'白名单用户ID'"
                        type="textarea"
                        v-model="baTable.form.items!.pre_rule_value"
                        prop="pre_rule_value"
                        :input-attr="{ rows: 3, placeholder: '优先购窗口内仅这些用户可购，多个用逗号分隔，如 10001,10002,10003' }"
                    />
                    <FormItem
                        v-else-if="Number(baTable.form.items!.pre_rule_type) === 1"
                        :label="'凭证藏品'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.pre_rule_value"
                        prop="pre_rule_value"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/nft.Collection/index', multiple: true, placeholder: '持有指定藏品模式下，持有以下任一藏品即有优先购资格' }"
                    />
                    <FormItem
                        :label="'窗口内每人限购'"
                        type="number"
                        v-model="baTable.form.items!.pre_limit"
                        prop="pre_limit"
                    />
                    <FormItem
                        :label="'发售状态'"
                        type="select"
                        v-model="baTable.form.items!.sale_status"
                        prop="sale_status"
                        :input-attr="{ content: { 'not_started': '未开始', 'on_sale': '发售中', 'ended': '已结束', 'sold_out': '已售罄' } }"
                    />
                    <FormItem
                        :label="'是否推荐'"
                        type="switch"
                        v-model="baTable.form.items!.is_recommend"
                        prop="is_recommend"
                        :input-attr="{ activeValue: 1, inactiveValue: 0 }"
                    />
                    <FormItem
                        :label="'允许寄售'"
                        type="switch"
                        v-model="baTable.form.items!.consign_open"
                        prop="consign_open"
                        :input-attr="{ activeValue: 1, inactiveValue: 0 }"
                    />
                    <FormItem
                        :label="'寄售限价下限'"
                        type="number"
                        v-model="baTable.form.items!.consign_price_min"
                        prop="consign_price_min"
                    />
                    <FormItem
                        :label="'寄售限价上限'"
                        type="number"
                        v-model="baTable.form.items!.consign_price_max"
                        prop="consign_price_max"
                    />
                    <FormItem
                        :label="'权重'"
                        type="number"
                        v-model="baTable.form.items!.weigh"
                        prop="weigh"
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
import { reactive, inject, useTemplateRef, watch } from 'vue'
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
    name: [buildValidatorData({ name: 'required', title: '藏品名称' })],
    category_id: [buildValidatorData({ name: 'required', title: '所属分类' })],
    price: [buildValidatorData({ name: 'required', title: '售价' })],
    stock: [buildValidatorData({ name: 'required', title: '发行量' })],
    creator: [buildValidatorData({ name: 'required', title: '发行方' })],
    consign_price_max: [
        {
            validator: (_rule, value, callback) => {
                if (Number(baTable.form.items?.consign_open) === 1 && !Number(value)) {
                    callback(new Error('开启寄售必须设置寄售限价上限'))
                } else if (Number(value) > 0 && Number(baTable.form.items?.consign_price_min) >= Number(value)) {
                    callback(new Error('寄售限价下限必须小于上限'))
                } else {
                    callback()
                }
            },
            trigger: 'blur',
        },
    ],
})

// pre_rule_value：type=1 时落库为逗号分隔字符串、回显转数组供 remoteSelect 使用；type=2 时为白名单用户ID文本
watch(
    () => baTable.form.items?.pre_rule_value,
    (val) => {
        if (Number(baTable.form.items?.pre_rule_type) === 1 && typeof val === 'string') {
            baTable.form.items!.pre_rule_value = val === '' ? [] : val.split(',')
        } else if (Number(baTable.form.items?.pre_rule_type) === 2 && Array.isArray(val)) {
            baTable.form.items!.pre_rule_value = val.join(',')
        }
    }
)
// 切换优先购资格方式时归一化字段类型（数组 ↔ 逗号串）
watch(
    () => baTable.form.items?.pre_rule_type,
    (t) => {
        const v = baTable.form.items?.pre_rule_value
        if (Number(t) === 1 && typeof v === 'string') {
            baTable.form.items!.pre_rule_value = v === '' ? [] : v.split(',')
        } else if (Number(t) !== 1 && Array.isArray(v)) {
            baTable.form.items!.pre_rule_value = v.join(',')
        }
    }
)
</script>

<style scoped lang="scss"></style>
