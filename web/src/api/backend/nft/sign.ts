import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Sign/'


export function getConfig() {
    return createAxios({
        url: url + 'config',
        method: 'get',
    })
}
