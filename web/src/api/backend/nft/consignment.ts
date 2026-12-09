import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Consignment/'

// 当前寄售手续费率
export const getFee = () => {
    return createAxios({
        url: '/admin/nft.Consignment/fee',
        method: 'get',
    })
}

// 保存寄售手续费率（0~100，最多两位小数）
export const saveFee = (rate: string) => {
    return createAxios(
        {
            url: '/admin/nft.Consignment/feeSave',
            method: 'post',
            data: { rate },
        },
        {
            showSuccessMessage: true,
        }
    )
}
