import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Wallet/'

export function getWalletLogs(params: { user_id?: number; type?: string; keyword?: string; start?: number; end?: number; page?: number; limit?: number }) {
    return createAxios({
        url: url + 'index',
        method: 'get',
        params,
    })
}

export const typeMap: Record<string, string> = {
    recharge: '充值',
    consume: '消费',
    income: '收款',
    expense: '支出',
    freeze: '冻结',
    unfreeze: '解冻',
    refund: '退款',
    admin_adjust: '后台调整',
}

export const typeTag: Record<string, string> = {
    recharge: 'success',
    consume: 'warning',
    income: 'success',
    expense: 'danger',
    freeze: 'warning',
    unfreeze: 'success',
    refund: 'info',
    admin_adjust: 'primary',
}
