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
                        :label="'下单用户'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.user_id"
                        prop="user_id"
                        :input-attr="{ pk: 'id', field: 'nickname', remoteUrl: '/admin/user.User/index' }"
                    />
                    <FormItem
                        :label="'藏品'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.collection_id"
                        prop="collection_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/nft.Collection/index' }"
                    />
                    <FormItem
                        :label="'数量'"
                        type="number"
                        v-model="baTable.form.items!.quantity"
                        prop="quantity"
                    />
                    <FormItem
                        :label="'单价'"
                        type="number"
                        v-model="baTable.form.items!.price"
                        prop="price"
                    />
                    <FormItem
                        :label="'总价'"
                        type="number"
                        v-model="baTable.form.items!.total_price"
                        prop="total_price"
                    />
                    <FormItem
                        :label="'实付'"
                        type="number"
                        v-model="baTable.form.items!.pay_price"
                        prop="pay_price"
                    />
                    <FormItem
                        :label="'支付方式'"
                        type="select"
                        v-model="baTable.form.items!.pay_type"
                        prop="pay_type"
                        :input-attr="{ content: { 'balance': '余额', 'alipay': '支付宝', 'wechat': '微信', 'chain': '链上支付' } }"
                    />
                    <FormItem
                        :label="'支付状态'"
                        type="select"
                        v-model="baTable.form.items!.pay_status"
                        prop="pay_status"
                        :input-attr="{ content: { 'unpaid': '未支付', 'paid': '已支付', 'refunded': '已退款' } }"
                    />
                    <FormItem
                        :label="'订单状态'"
                        type="select"
                        v-model="baTable.form.items!.status"
                        prop="status"
                        :input-attr="{ content: { 'pending': '待支付', 'paid': '已支付', 'cancelled': '已取消', 'refunding': '退款中', 'refunded': '已退款', 'completed': '已完成' } }"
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

const rules: Partial<Record<string, FormItemRule[]>> = reactive({})
</script>

<style scoped lang="scss"></style>
