<script lang="ts">
import { computed, createVNode, defineComponent, h, type CSSProperties } from 'vue'
import { isExternal } from '/@/utils/common'
import { resolveIcon } from '/@/components/icon/lucide'
import Svg from '/@/components/icon/svg/index.vue'

export default defineComponent({
    name: 'Icon',
    props: {
        name: {
            type: String,
            required: true,
        },
        size: {
            type: [String, Number],
            default: '18px',
        },
        color: {
            type: String,
            default: '#000000',
        },
    },
    setup(props) {
        const iconStyle = computed((): CSSProperties => {
            const { size, color } = props
            const s = `${String(size).replace('px', '')}px`
            return {
                fontSize: s,
                color: color,
            }
        })

        return () => {
            const rawSize = props.size as string | number
            const sizePx = typeof rawSize === 'number' ? rawSize : Number(String(rawSize).replace('px', '')) || 18

            // local- 前缀 / 外链：本地 SVG 雪碧图，保持原有渲染方式
            if (props.name.startsWith('local-') || isExternal(props.name)) {
                return createVNode(Svg, { name: props.name, size: `${sizePx}px`, color: props.color })
            }

            // 其余全部走 Lucide 描边图标体系（项目锁定唯一图标库）
            // 颜色统一由 CSS currentColor 控制，保证悬停/激活态可正确变色
            const lucideComponent = resolveIcon(props.name)
            if (lucideComponent) {
                return h(lucideComponent, {
                    class: 'icon lucide-icon',
                    size: sizePx,
                    'stroke-width': 1.6,
                    'aria-hidden': 'true',
                })
            }

            // 兜底
            return createVNode('i', { class: [props.name, 'icon'], style: iconStyle.value })
        }
    },
})
</script>

<style scoped>
.lucide-icon {
    display: inline-block;
    vertical-align: middle;
    flex-shrink: 0;
}
</style>
