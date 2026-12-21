import createAxios from '/@/utils/axios'

export const url = '/admin/nft.NoticeCategory/'

// 分类列表（含各分类在用公告数）
export const getNoticeCategoryList = () => {
    return createAxios({
        url: '/admin/nft.NoticeCategory/index',
        method: 'get',
    })
}

// 添加/编辑（带 id 为编辑）
export const saveNoticeCategory = (data: Record<string, any>) => {
    return createAxios(
        {
            url: '/admin/nft.NoticeCategory/save',
            method: 'post',
            data,
        },
        {
            showSuccessMessage: true,
        }
    )
}

// 删除（在用分类不可删）
export const delNoticeCategory = (id: number) => {
    return createAxios(
        {
            url: '/admin/nft.NoticeCategory/del',
            method: 'post',
            params: { id },
        },
        {
            showSuccessMessage: true,
        }
    )
}

// 显隐切换
export const toggleNoticeCategoryStatus = (id: number, status: number) => {
    return createAxios({
        url: '/admin/nft.NoticeCategory/status',
        method: 'post',
        params: { id, status },
    })
}
