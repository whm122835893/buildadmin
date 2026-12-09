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
                        :label="'渠道类别'"
                        type="radio"
                        v-model="baTable.form.items!.channel"
                        prop="channel"
                        :input-attr="{ content: { 'pay': '支付' } }"
                    />
                    <FormItem
                        :label="'渠道名称'"
                        type="string"
                        v-model="baTable.form.items!.name"
                        prop="name"
                    />
                    <FormItem
                        :label="'启用'"
                        type="switch"
                        v-model="baTable.form.items!.enabled"
                        prop="enabled"
                        :input-attr="{ activeValue: 1, inactiveValue: 0 }"
                    />
                    <FormItem
                        :label="'渠道参数'"
                        type="textarea"
                        v-model="baTable.form.items!.config"
                        prop="config"
                        :input-attr="{ rows: 8, placeholder: 'JSON 格式，如：{&quot;sys_id&quot;:&quot;&quot;,&quot;merchant_id&quot;:&quot;&quot;,&quot;gateway&quot;:&quot;&quot;}' }"
                    />
                    <FormItem
                        :label="'排序'"
                        type="number"
                        v-model="baTable.form.items!.weigh"
                        prop="weigh"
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
    name: [buildValidatorData({ name: 'required', title: '渠道名称' })],
})
</script>

<style scoped lang="scss"></style>
