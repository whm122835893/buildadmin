import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Kingkong/'

// 列表（含样式配置 + 内置图标键清单）
export const getKingkongList = () => {
    return createAxios({
        url: '/admin/nft.Kingkong/index',
        method: 'get',
    })
}

// 添加/编辑（带 id 为编辑）
export const saveKingkong = (data: Record<string, any>) => {
    return createAxios(
        {
            url: '/admin/nft.Kingkong/save',
            method: 'post',
            data,
        },
        {
            showSuccessMessage: true,
        }
    )
}

// 删除
export const delKingkong = (id: number) => {
    return createAxios(
        {
            url: '/admin/nft.Kingkong/del',
            method: 'post',
            params: { id },
        },
        {
            showSuccessMessage: true,
        }
    )
}

// 显隐切换
export const toggleKingkongStatus = (id: number, status: number) => {
    return createAxios({
        url: '/admin/nft.Kingkong/status',
        method: 'post',
        params: { id, status },
    })
}

// 排序
export const sortKingkong = (id: number, weigh: number) => {
    return createAxios({
        url: '/admin/nft.Kingkong/sort',
        method: 'post',
        params: { id, weigh },
    })
}

// 图标样式模板切换
export const setKingkongShape = (shape: string) => {
    return createAxios(
        {
            url: '/admin/nft.Kingkong/shape',
            method: 'post',
            params: { shape },
        },
        {
            showSuccessMessage: true,
        }
    )
}
