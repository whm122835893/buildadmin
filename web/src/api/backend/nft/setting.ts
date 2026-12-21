import createAxios from '/@/utils/axios'

// 运营参数列表（brand 分组单独返回 + 分组列表）
export const getSettings = () => {
    return createAxios({
        url: '/admin/nft.Setting/index',
        method: 'get',
    })
}

// 保存参数（data: { name: value, ... }）
export const saveSettings = (data: Record<string, any>) => {
    return createAxios(
        {
            url: '/admin/nft.Setting/save',
            method: 'post',
            data: { data },
        },
        {
            showSuccessMessage: true,
        }
    )
}
