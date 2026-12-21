import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Agreement/'

export function getAgreementHistory(id: number) {
    return createAxios({
        url: url + 'history',
        method: 'get',
        params: { id },
    })
}
