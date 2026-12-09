<template>
    <el-scrollbar ref="layoutMenuScrollbarRef" class="children-vertical-menus-scrollbar">
        <el-menu
            class="layouts-menu-vertical-children"
            :collapse-transition="false"
            :unique-opened="config.layout.menuUniqueOpened"
            :default-active="state.defaultActive"
            :collapse="config.layout.menuCollapse"
            ref="layoutMenuRef"
        >
            <MenuTree v-if="navTabs.state.childrenMenus.length > 0" :menus="navTabs.state.childrenMenus" />
        </el-menu>
    </el-scrollbar>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, useTemplateRef } from 'vue'
import type { RouteLocationNormalizedLoaded } from 'vue-router'
import { onBeforeRouteUpdate, useRoute } from 'vue-router'
import MenuTree from '/@/layouts/backend/components/menus/menuTree.vue'
import { useConfig } from '/@/stores/config'
import { useNavTabs } from '/@/stores/navTabs'
import { layoutMenuRef } from '/@/stores/refs'
import { getMenuKey } from '/@/utils/router'

const config = useConfig()
const navTabs = useNavTabs()
const route = useRoute()

const layoutMenuScrollbarRef = useTemplateRef('layoutMenuScrollbarRef')

const state: {
    defaultActive: string
} = reactive({
    defaultActive: '',
})

const verticalMenusScrollbarHeight = computed(() => {
    const menuTopBarHeight = config.layout.menuShowTopBar ? 60 : 0
    const asideFooterToolbarHeight = config.layout.menuCollapse ? 100 : 50
    return 'calc(100% - ' + (menuTopBarHeight + asideFooterToolbarHeight) + 'px)'
})

/**
 * 激活当前路由的菜单
 */
const currentRouteActive = (currentRoute: RouteLocationNormalizedLoaded) => {
    // 以路由 fullPath 匹配的菜单优先，且 fullPath 无匹配时，回退到 path 的匹配菜单
    const tabView = navTabs.getTabsViewDataByRoute(currentRoute)
    if (tabView) {
        state.defaultActive = getMenuKey(tabView, tabView.meta!.matched as string)
    }

    let routeChildren = navTabs.getTabsViewDataByRoute(currentRoute, 'above')
    if (routeChildren) {
        if (routeChildren.children && routeChildren.children.length > 0) {
            navTabs.setChildrenMenus(routeChildren.children)
        } else {
            navTabs.setChildrenMenus([routeChildren])
        }
    } else {
        navTabs.setChildrenMenus([])
    }
}

/**
 * 侧栏菜单滚动条滚动到激活菜单所在位置
 */
const verticalMenusScroll = () => {
    setTimeout(() => {
        let activeMenu: HTMLElement | null = document.querySelector('.el-menu.layouts-menu-vertical-children li.is-active')
        if (activeMenu) {
            layoutMenuScrollbarRef.value?.setScrollTop(activeMenu.offsetTop)
        }
    }, 500)
}

onMounted(() => {
    currentRouteActive(route)
    verticalMenusScroll()
})

onBeforeRouteUpdate((to) => {
    currentRouteActive(to)
})
</script>

<style scoped lang="scss">
.children-vertical-menus-scrollbar {
    height: v-bind(verticalMenusScrollbarHeight);
    background-color: color-mix(in srgb, v-bind('config.getColorVal("menuBackground")') 75%, transparent);

    // 顶部预留 24px 过渡空间：第一个菜单项上方的反弧过渡块原本会被滚动容器裁剪
    :deep(.el-scrollbar__view) {
        padding-top: 24px;
    }
}
.layouts-menu-vertical-children {
    border: 0;
    --el-menu-bg-color: transparent;
    --el-menu-text-color: v-bind('config.getColorVal("menuColor")');
    --el-menu-active-color: v-bind('config.getColorVal("menuActiveColor")');
    --el-menu-hover-bg-color: color-mix(in srgb, v-bind('config.getColorVal("menuHoverBackground")') 70%, transparent);
    --el-menu-active-bg-color: v-bind('config.getColorVal("menuActiveBackground")');

    // 激活项所在的父级子菜单容器保持菜单底色（原版会把整行涂成高亮色，彩色主题下突兀）
    :deep(li.el-sub-menu.is-active) {
        background-color: transparent;
    }

    // 激活菜单项：右侧反曲线圆角（白色高亮条与侧边栏右缘衔接处内凹过渡）
    :deep(.el-menu-item.is-active) {
        position: relative;
        // 左侧 25px 圆角 + 左侧与侧边栏留 15px 空隙（文字位置由 padding 补偿保持不动）
        border-radius: 25px 0 0 25px;
        margin-left: 15px;
        padding-left: calc(var(--el-menu-base-level-padding) - 15px);

        &::before,
        &::after {
            content: '';
            position: absolute;
            right: 0;
            width: 24px;
            height: 24px;
            pointer-events: none;
        }
        &::before {
            bottom: 100%;
            background: radial-gradient(circle at 0 0, transparent 24px, var(--el-menu-active-bg-color) 24px);
        }
        &::after {
            top: 100%;
            background: radial-gradient(circle at 0 100%, transparent 24px, var(--el-menu-active-bg-color) 24px);
        }
    }

    // 折叠态图标模式：激活块不缩进
    &.el-menu--collapse :deep(.el-menu-item.is-active) {
        margin-left: 0;
        padding-left: var(--el-menu-base-level-padding);
    }
}
</style>
