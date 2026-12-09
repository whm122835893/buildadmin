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
                        :label="'藏品'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.collection_id"
                        prop="collection_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/nft.Collection/index' }"
                    />
                    <FormItem
                        :label="'申购份数'"
                        type="number"
                        v-model="baTable.form.items!.total_number"
                        prop="total_number"
                    />
                    <FormItem
                        :label="'中签份数'"
                        type="number"
                        v-model="baTable.form.items!.win_number"
                        prop="win_number"
                    />
                    <FormItem
                        :label="'每人限购'"
                        type="number"
                        v-model="baTable.form.items!.per_limit"
                        prop="per_limit"
                        :input-attr="{ min: 1, precision: 0 }"
                    />
                    <FormItem
                        :label="'购买截止'"
                        type="datetime"
                        v-model="baTable.form.items!.buy_deadline"
                        prop="buy_deadline"
                        :placeholder="'中签后支付截止时间，可留空'"
                    />
                    <FormItem
                        :label="'开始时间'"
                        type="datetime"
                        v-model="baTable.form.items!.start_time"
                        prop="start_time"
                    />
                    <FormItem
                        :label="'截止时间'"
                        type="datetime"
                        v-model="baTable.form.items!.end_time"
                        prop="end_time"
                    />
                    <FormItem
                        :label="'状态'"
                        type="select"
                        v-model="baTable.form.items!.status"
                        prop="status"
                        :input-attr="{ content: { 'draft': '草稿', 'not_started': '申购中', 'drawing': '已开奖', 'finished': '已结束' } }"
                    />
                    <FormItem
                        :label="'备注'"
                        type="textarea"
                        v-model="baTable.form.items!.remark"
                        prop="remark"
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
import { reactive, inject, useTemplateRef } from 'vue'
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
</script>

<style scoped lang="scss"></style>
