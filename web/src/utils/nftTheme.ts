/**
 * 后台配色引擎（对齐 houtai 双通道方案：页面颜色 --nft-theme-* + 侧边栏颜色 --nft-side-*）
 * 模式：sync_c=后台跟随 C 端主题色；custom=自主配色（页面色/侧边栏色独立选择，随时可换）
 * 从主色派生：深色(hover/文字)、浅色系(Element Plus light-3/5/7/8/9)、低饱和色自动中性化
 */
const hex2rgb = (h: string): number[] | null => {
    const s = (h || '').replace('#', '')
    if (s.length === 3) return [parseInt(s[0] + s[0], 16), parseInt(s[1] + s[1], 16), parseInt(s[2] + s[2], 16)]
    if (!/^[0-9a-f]{6}$/i.test(s)) return null
    const n = parseInt(s, 16)
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255]
}

const rgb2hex = (rgb: number[]) => '#' + rgb.map((v) => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, '0')).join('')

const mix = (rgb: number[], t: number, to: number[] = [255, 255, 255]) => rgb.map((v, i) => v + (to[i] - v) * t)

/** 主题色预设（对齐 houtai THEME_PRESETS） */
export const THEME_PRESETS: [string, string][] = [
    ['#4a8ff7', '科技蓝'],
    ['#e0343c', '中国红'],
    ['#18b566', '翡翠绿'],
    ['#ff7d1f', '活力橙'],
    ['#7c4dff', '典雅紫'],
    ['#00b8d4', '青碧'],
    ['#3a4356', '石墨黑'],
    ['#8a94a6', '象牙白'],
]

const deriveDark = (rgb: number[]) => mix(rgb, 0.18, [0, 0, 0])
const deriveLight = (rgb: number[]) => mix(rgb, 0.3)
const toStr = (v: number[]) => v.map((x) => Math.round(x)).join(',')
// CSS 现代语法 rgb(R G B / alpha) 要求空格分隔；逗号分隔值 + 斜杠透明度会被浏览器整体丢弃
const toCssStr = (v: number[]) => v.map((x) => Math.round(x)).join(' ')

/** 记录最近一次页面主色 RGB（侧边栏「跟随页面」时复用同一派生） */
let lastPageRgb = hex2rgb('#4a8ff7')!

/**
 * 应用页面主题色：写入 Element Plus 全局 CSS 变量（即时预览 + 保存后持久）
 */
export function applyAdminTheme(hex: string) {
    const rgb = hex2rgb(hex)
    if (!rgb) return
    lastPageRgb = rgb
    const mx = Math.max(...rgb)
    const mn = Math.min(...rgb)
    // 低饱和色（白/灰主题）自动中性化派生色，避免大面积发灰发脏
    const soft = mx === 0 ? true : (mx - mn) / mx < 0.18
    const dark2 = deriveDark(rgb)
    const light3 = soft ? [140, 146, 156] : deriveLight(rgb)
    const root = document.documentElement.style
    root.setProperty('--el-color-primary', rgb2hex(rgb))
    root.setProperty('--el-color-primary-dark-2', rgb2hex(dark2))
    root.setProperty('--el-color-primary-light-3', rgb2hex(light3))
    root.setProperty('--el-color-primary-light-5', rgb2hex(mix(rgb, 0.5)))
    root.setProperty('--el-color-primary-light-7', rgb2hex(mix(rgb, 0.7)))
    root.setProperty('--el-color-primary-light-8', rgb2hex(mix(rgb, 0.8)))
    root.setProperty('--el-color-primary-light-9', rgb2hex(mix(rgb, 0.9)))
    root.setProperty('--nft-theme-rgb', toStr(rgb))
    root.setProperty('--nft-theme-deep-rgb', toStr(dark2))
    root.setProperty('--nft-theme-light-rgb', toStr(light3))
    document.documentElement.setAttribute('data-nft-theme', rgb2hex(rgb))
}

/**
 * 应用侧边栏颜色（独立于页面颜色）
 * @param hex 侧边栏色值；传空字符串 = 跟随页面主色（side 变量对齐当前页面派生值）
 */
export function applyNftSidebar(hex: string) {
    const rgb = hex2rgb(hex) || lastPageRgb
    const dark2 = deriveDark(rgb)
    const light3 = deriveLight(rgb)
    const root = document.documentElement.style
    if (hex2rgb(hex)) {
        // 自主侧边栏色：开启 html 标记，侧边栏着色规则命中
        root.setProperty('--nft-side-rgb', toCssStr(rgb))
        root.setProperty('--nft-side-deep-rgb', toCssStr(dark2))
        root.setProperty('--nft-side-light-rgb', toCssStr(light3))
        document.documentElement.setAttribute('data-nft-side', 'custom')
    } else {
        // 跟随页面主色：移除标记，侧边栏保持默认玻璃样式
        root.removeProperty('--nft-side-rgb')
        root.removeProperty('--nft-side-deep-rgb')
        root.removeProperty('--nft-side-light-rgb')
        document.documentElement.removeAttribute('data-nft-side')
    }
}

/**
 * 按配色方案即时应用（设置页点色块预览 / 保存 / 壳层启动共用）
 * @param mode sync_c=跟随 C 端主题色；custom=自主配色
 * @param page 页面主色（custom 模式生效；sync_c 下被 site_theme 覆盖）
 * @param side 侧边栏色（空 = 跟随页面主色）
 * @param siteTheme C 端主题色（sync_c 模式的页面主色来源）
 */
export function applyScheme(mode: string, page: string, side: string, siteTheme: string) {
    const pageHex = mode === 'custom' ? page || siteTheme || '#4a8ff7' : siteTheme || '#4a8ff7'
    applyAdminTheme(pageHex)
    applyNftSidebar(mode === 'custom' ? side : '')
    try {
        localStorage.setItem('nft-theme-scheme', JSON.stringify({ mode, page: pageHex, side }))
    } catch {
        // localStorage 不可用时忽略缓存
    }
}

/**
 * 登录后拉取配色方案并应用（持久生效入口；失败静默跳过）
 */
export function fetchAndApplyTheme() {
    return import('/@/api/backend/nft/setting')
        .then(({ getSettings }) => getSettings())
        .then((res: any) => {
            const brand = res?.data?.brand || {}
            const mode = (brand.theme_mode as string) || 'sync_c'
            const page = (brand.theme_page_color as string) || ''
            const side = (brand.theme_side_color as string) || ''
            const siteTheme = (brand.theme_color as string) || ''
            applyScheme(mode, page, side, siteTheme)
        })
        .catch(() => {})
}
