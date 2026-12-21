import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Transfer/'

export function revokeTransfer(id: number, reason: string) {
    return createAxios({
        url: url + 'revoke',
        method: 'post',
        data: { id, reason },
    })
}
