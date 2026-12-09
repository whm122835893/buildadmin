<template>
    <div class="nft-dashboard">
        <!-- 页头：标题 + 时间范围 -->
        <div class="page-head">
            <div class="page-title">数据总览</div>
            <div class="range-pills">
                <button v-for="r in ranges" :key="r.value" type="button" :class="['range-pill', { active: range === r.value }]" @click="setRange(r.value)">
                    {{ r.label }}
                </button>
            </div>
        </div>

        <!-- 彩色渐变统计卡 -->
        <el-row :gutter="16">
            <el-col v-for="c in cards" :key="c.key" :xs="12" :sm="12" :md="6">
                <div class="gradient-card" :class="c.theme">
                    <span class="gc-tag">{{ c.tag }}</span>
                    <div class="gc-value">{{ c.format(stats) }}</div>
                    <div class="gc-foot">
                        <span class="gc-change">{{ trendText(changes[c.key + '_change']) }}</span>
                        <svg class="gc-spark" viewBox="0 0 80 32" aria-hidden="true">
                            <polyline :points="c.spark" fill="none" stroke="rgba(255, 255, 255, 0.55)" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </div>
                </div>
            </el-col>
        </el-row>

        <el-row :gutter="16">
            <!-- 营收趋势 -->
            <el-col :xs="24" :md="16">
                <el-card shadow="never" class="block-card">
                    <div class="card-head">
                        <span class="card-title">营收趋势</span>
                        <div class="legend">
                            <span class="legend-item"><i class="legend-dot" style="background: #10b981"></i>收入</span>
                            <span class="legend-item"><i class="legend-dot" style="background: #fb7185"></i>退款/取消</span>
                        </div>
                    </div>
                    <div ref="revenueRef" class="revenue-chart"></div>
                </el-card>
            </el-col>

            <!-- 订单状态 -->
            <el-col :xs="24" :md="8">
                <el-card shadow="never" class="block-card status-card">
                    <div class="card-head">
                        <span class="card-title">订单状态</span>
                    </div>
                    <div ref="statusRef" class="status-chart"></div>
                    <div class="status-mini">
                        <div class="sm-item">
                            <div class="sm-num">{{ formatInt(stats.received) }}</div>
                            <div class="sm-label">已完成</div>
                        </div>
                        <div class="sm-item">
                            <div class="sm-num">{{ formatInt(stats.booked) }}</div>
                            <div class="sm-label">待支付</div>
                        </div>
                        <div class="sm-item">
                            <div class="sm-num">{{ formatInt(stats.canceled) }}</div>
                            <div class="sm-label">退款/取消</div>
                        </div>
                    </div>
                </el-card>
            </el-col>
        </el-row>

        <el-row :gutter="16">
            <!-- 最新订单 -->
            <el-col :xs="24" :md="16">
                <el-card shadow="never" class="block-card">
                    <div class="card-head">
                        <span class="card-title">最新订单</span>
                    </div>
                    <el-table :data="orders" size="default">
                        <el-table-column prop="order_no" label="订单号" min-width="140" show-overflow-tooltip />
                        <el-table-column label="用户" min-width="100" show-overflow-tooltip>
                            <template #default="{ row }">{{ row.user?.nickname || '用户#' + row.user_id }}</template>
                        </el-table-column>
                        <el-table-column label="时间" min-width="150" align="center">
                            <template #default="{ row }">{{ timeFormat(row.createtime, 'yyyy-mm-dd hh:MM') }}</template>
                        </el-table-column>
                        <el-table-column label="金额" min-width="90" align="right">
                            <template #default="{ row }">¥{{ formatMoney(row.pay_price || row.total_price) }}</template>
                        </el-table-column>
                        <el-table-column label="状态" min-width="90" align="center">
                            <template #default="{ row }">
                                <el-tag :type="orderTag(row.status).type" size="small" round>{{ orderTag(row.status).text }}</el-tag>
                            </template>
                        </el-table-column>
                    </el-table>
                </el-card>
            </el-col>

            <!-- 系列销售追踪 -->
            <el-col :xs="24" :md="8">
                <el-card shadow="never" class="block-card">
                    <div class="card-head">
                        <span class="card-title">系列销售追踪</span>
                        <span class="head-pill">成交额 Top 5</span>
                    </div>
                    <div class="track-list">
                        <div v-for="(t, i) in tracking" :key="i" class="track-row">
                            <span class="t-index">{{ i + 1 }}</span>
                            <span class="t-name">{{ t.name }}</span>
                            <span class="t-cnt">{{ t.cnt }} 单</span>
                            <span class="t-amount">¥{{ formatMoney(t.amount) }}</span>
                        </div>
                        <el-empty v-if="!tracking.length" :image-size="80" description="暂无数据" />
                    </div>
                </el-card>
            </el-col>
        </el-row>
    </div>
</template>

<script setup lang="ts">
import { onMounted, onBeforeUnmount, reactive, ref, useTemplateRef } from 'vue'
import * as echarts from 'echarts'
import { stats as getStats, trend as getTrend, status as getStatus, recent as getRecent, tracking as getTracking } from '/@/api/backend/nft/dashboard'
import { timeFormat } from '/@/utils/common'

defineOptions({
    name: 'nft/dashboard',
})

const revenueRef = useTemplateRef('revenueRef')
const statusRef = useTemplateRef('statusRef')

const ranges = [
    { label: '近 7 天', value: 7 },
    { label: '近 30 天', value: 30 },
    { label: '近一年', value: 365 },
]
const range = ref(7)
const stats = reactive<anyObj>({})
const orders = ref<anyObj[]>([])
const tracking = ref<anyObj[]>([])
const changes = reactive<anyObj>({})

// 语义色 Token：四张统计卡为各自单色系渐变（避免多色系直混）
const cards = [
    { key: 'revenue', tag: '总成交额', theme: 'pink', spark: '2,26 14,20 26,24 38,12 50,16 62,6 78,10', format: (s: anyObj) => '¥' + formatMoney(s.total_sales) },
    { key: 'users', tag: '用户总数', theme: 'purple', spark: '2,22 14,26 26,14 38,18 50,8 62,14 78,4', format: (s: anyObj) => formatInt(s.user_count) },
    { key: 'collections', tag: '在售藏品', theme: 'green', spark: '2,10 14,16 26,8 38,20 50,14 62,22 78,12', format: (s: anyObj) => formatInt(s.on_sale_count) },
    { key: 'chain', tag: '链上藏品', theme: 'amber', spark: '2,18 14,10 26,18 38,8 50,20 62,14 78,22', format: (s: anyObj) => formatInt(s.total_user_collections) },
]

let revenueChart: echarts.ECharts | null = null
let statusChart: echarts.ECharts | null = null

const formatMoney = (v: any) => {
    const n = Number(v || 0)
    if (n >= 100000000) return (n / 100000000).toFixed(2) + '亿'
    if (n >= 10000) return (n / 10000).toFixed(2) + 'w'
    return n.toFixed(2)
}

const formatInt = (v: any) => {
    const n = Number(v || 0)
    if (n >= 10000) return (n / 10000).toFixed(1) + 'w'
    if (n >= 1000) return Number(n.toFixed(0)).toLocaleString()
    return String(n)
}

const trendText = (v: any) => {
    const n = Number(v || 0)
    return (n >= 0 ? '+' : '') + n + '% 较上期'
}

const orderTag = (status: string) => {
    const map: anyObj = {
        pending: { text: '待支付', type: 'info' },
        paid: { text: '已支付', type: 'primary' },
        completed: { text: '已完成', type: 'success' },
        refunding: { text: '退款中', type: 'warning' },
        refunded: { text: '已退款', type: 'danger' },
        cancelled: { text: '已取消', type: 'info' },
    }
    return map[status] || { text: status, type: 'info' }
}

const renderRevenue = (days: string[], income: number[], outcome: number[]) => {
    if (!revenueRef.value) return
    revenueChart = revenueChart || echarts.init(revenueRef.value)
    revenueChart.setOption({
        tooltip: { trigger: 'axis' },
        legend: { show: false },
        grid: { left: 46, right: 16, top: 30, bottom: 26 },
        xAxis: { type: 'category', boundaryGap: false, data: days, axisLine: { lineStyle: { color: '#e5e7f0' } }, axisTick: { show: false }, axisLabel: { color: '#8f95a8' } },
        yAxis: {
            type: 'value',
            splitLine: { lineStyle: { color: '#eef0f6' } },
            axisLabel: { color: '#8f95a8', formatter: (v: number) => (v >= 10000 ? v / 10000 + 'w' : v >= 1000 ? v / 1000 + 'k' : v) },
        },
        series: [
            {
                name: '收入',
                type: 'line',
                smooth: 0.6,
                symbol: 'none',
                data: income,
                itemStyle: { color: '#10b981' },
                lineStyle: { width: 2.5, color: '#10b981' },
                areaStyle: {
                    color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                        { offset: 0, color: 'rgba(16, 185, 129, 0.22)' },
                        { offset: 1, color: 'rgba(16, 185, 129, 0.01)' },
                    ]),
                },
                markPoint: {
                    symbol: 'roundRect',
                    symbolSize: [64, 24],
                    symbolOffset: [0, -20],
                    itemStyle: { color: '#10b981' },
                    label: { color: '#fff', fontSize: 12, formatter: (p: any) => '+' + formatMoney(p.value) },
                    data: [{ type: 'max', name: '峰值' }],
                },
            },
            {
                name: '退款/取消',
                type: 'line',
                smooth: 0.6,
                symbol: 'none',
                data: outcome,
                itemStyle: { color: '#fb7185' },
                lineStyle: { width: 2.5, color: '#fb7185' },
                areaStyle: {
                    color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                        { offset: 0, color: 'rgba(251, 113, 133, 0.18)' },
                        { offset: 1, color: 'rgba(251, 113, 133, 0.01)' },
                    ]),
                },
                markPoint: {
                    symbol: 'roundRect',
                    symbolSize: [64, 24],
                    symbolOffset: [0, -20],
                    itemStyle: { color: '#fb7185' },
                    label: { color: '#fff', fontSize: 12, formatter: (p: any) => '-' + formatMoney(p.value) },
                    data: [{ type: 'max', name: '峰值' }],
                },
            },
        ],
    })
}

const renderStatus = (s: anyObj) => {
    if (!statusRef.value) return
    statusChart = statusChart || echarts.init(statusRef.value)
    const received = Number(s.received || 0)
    const booked = Number(s.booked || 0)
    const progress = Number(s.progress || 0)
    const canceled = Number(s.canceled || 0)
    const total = received + booked + progress + canceled
    const rate = total ? Math.round((received / total) * 100) : 0
    statusChart.setOption({
        tooltip: { trigger: 'item', formatter: '{b}: {c} ({d}%)' },
        title: {
            text: rate + '%',
            subtext: '完成率',
            left: 'center',
            top: '34%',
            itemGap: 4,
            textStyle: { fontSize: 26, fontWeight: 700, color: '#1f2d5a' },
            subtextStyle: { fontSize: 12, color: '#8f95a8' },
        },
        series: [
            {
                type: 'pie',
                radius: ['58%', '80%'],
                center: ['50%', '42%'],
                itemStyle: { borderColor: '#fff', borderWidth: 3, borderRadius: 6 },
                label: { show: false },
                emphasis: { scale: false },
                data: [
                    { value: received, name: '已完成', itemStyle: { color: '#8b5cf6' } },
                    { value: booked, name: '待支付', itemStyle: { color: '#10b981' } },
                    { value: progress, name: '进行中', itemStyle: { color: '#f59e0b' } },
                    { value: canceled, name: '退款/取消', itemStyle: { color: '#fb7185' } },
                ],
            },
        ],
    })
}

const onResize = () => {
    revenueChart?.resize()
    statusChart?.resize()
}

const loadData = async () => {
    const [statsRes, trendRes, statusRes, recentRes, trackRes] = await Promise.all([
        getStats({ days: range.value }),
        getTrend({ days: range.value }),
        getStatus(),
        getRecent(),
        getTracking(),
    ])
    Object.keys(stats).forEach((k) => delete stats[k])
    Object.assign(stats, statusRes.data, statsRes.data)
    changes.revenue_change = statsRes.data.revenue_change
    changes.users_change = statsRes.data.users_change
    changes.collections_change = statsRes.data.collections_change
    changes.chain_change = statsRes.data.chain_change
    orders.value = recentRes.data.orders || []
    tracking.value = trackRes.data.items || []
    renderRevenue(trendRes.data.days || [], trendRes.data.income || [], trendRes.data.outcome || [])
    renderStatus(statusRes.data)
}

const setRange = (v: number) => {
    if (range.value === v) return
    range.value = v
    loadData()
}

onMounted(async () => {
    await loadData()
    window.addEventListener('resize', onResize)
})

onBeforeUnmount(() => {
    window.removeEventListener('resize', onResize)
    revenueChart?.dispose()
    statusChart?.dispose()
})
</script>

<style scoped lang="scss">
.nft-dashboard {
    padding: 4px 4px 20px;
}

// 页头
.page-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    margin: 8px 4px 18px;
    .page-title {
        font-size: 20px;
        font-weight: 700;
        color: var(--el-text-color-primary);
    }
    .range-pills {
        display: flex;
        gap: 8px;
    }
    .range-pill {
        border: none;
        background: var(--ba-bg-color-overlay);
        padding: 7px 16px;
        border-radius: 999px;
        font-size: 12px;
        color: var(--el-text-color-secondary);
        cursor: pointer;
        transition: background-color 0.2s ease, color 0.2s ease;
        &:hover {
            color: var(--el-color-primary);
        }
        &.active {
            background: var(--el-color-primary);
            color: #fff;
        }
    }
}

// 彩色渐变统计卡（单色系渐变，语义色集中定义）
.gradient-card {
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    min-height: 122px;
    padding: 16px 18px;
    margin-bottom: 16px;
    border-radius: 16px;
    color: #fff;
    overflow: hidden;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    &:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 24px -8px rgba(31, 45, 90, 0.35);
    }
    &.pink {
        background: linear-gradient(135deg, #fb9db1 0%, #f8719f 100%);
        box-shadow: 0 8px 20px -8px rgba(248, 113, 159, 0.55);
    }
    &.purple {
        background: linear-gradient(135deg, #b9a5fb 0%, #8b5cf6 100%);
        box-shadow: 0 8px 20px -8px rgba(139, 92, 246, 0.55);
    }
    &.green {
        background: linear-gradient(135deg, #6fe3b1 0%, #10b981 100%);
        box-shadow: 0 8px 20px -8px rgba(16, 185, 129, 0.55);
    }
    &.amber {
        background: linear-gradient(135deg, #fcd34d 0%, #f59e0b 100%);
        box-shadow: 0 8px 20px -8px rgba(245, 158, 11, 0.55);
    }
    .gc-tag {
        align-self: flex-start;
        padding: 3px 10px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.25);
        font-size: 12px;
    }
    .gc-value {
        margin: 12px 0 8px;
        font-size: 26px;
        font-weight: 700;
        letter-spacing: 0.5px;
    }
    .gc-foot {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        font-size: 12px;
        opacity: 0.92;
        .gc-spark {
            width: 72px;
            height: 28px;
        }
    }
}

// 白色内容卡
.block-card {
    margin-bottom: 16px;
    :deep(.el-card__body) {
        padding: 18px 20px;
    }
    .card-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 6px;
        .card-title {
            font-size: 15px;
            font-weight: 700;
            color: var(--el-text-color-primary);
        }
        .head-pill {
            padding: 4px 12px;
            border-radius: 999px;
            border: 1px solid var(--el-border-color-extra-light);
            background: var(--ba-bg-color);
            font-size: 12px;
            color: var(--el-text-color-secondary);
        }
        .legend {
            display: flex;
            align-items: center;
            gap: 14px;
            font-size: 12px;
            color: var(--el-text-color-secondary);
            .legend-item {
                display: inline-flex;
                align-items: center;
                gap: 5px;
            }
            .legend-dot {
                display: inline-block;
                width: 8px;
                height: 8px;
                border-radius: 50%;
            }
        }
    }
}

.revenue-chart {
    width: 100%;
    height: 320px;
}

.status-card {
    .status-chart {
        width: 100%;
        height: 210px;
    }
    .status-mini {
        display: flex;
        justify-content: space-between;
        margin-top: 4px;
        padding: 0 8px;
        .sm-item {
            text-align: center;
            .sm-num {
                font-size: 18px;
                font-weight: 700;
                color: var(--el-text-color-primary);
            }
            .sm-label {
                margin-top: 2px;
                font-size: 12px;
                color: var(--el-text-color-secondary);
            }
        }
    }
}

// 系列追踪列表
.track-list {
    .track-row {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 11px 0;
        border-bottom: 1px solid var(--el-border-color-extra-light);
        &:last-child {
            border-bottom: none;
        }
        .t-index {
            flex-shrink: 0;
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: var(--ba-bg-color);
            font-size: 12px;
            color: var(--el-text-color-secondary);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .t-name {
            flex: 1;
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 13px;
            color: var(--el-text-color-primary);
        }
        .t-cnt {
            flex-shrink: 0;
            font-size: 12px;
            color: var(--el-text-color-secondary);
        }
        .t-amount {
            flex-shrink: 0;
            font-size: 13px;
            font-weight: 600;
            color: var(--el-text-color-primary);
        }
    }
}
</style>
