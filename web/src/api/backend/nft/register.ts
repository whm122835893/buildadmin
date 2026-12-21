import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Register/'

export function getRegisterIndex(keyword = '', page = 1, limit = 10) {
    return createAxios({
        url: url + 'index',
        method: 'get',
        params: { keyword, page, limit },
    })
}

export function saveRegisterConfig(data: ApiResponse) {
    return createAxios({
        url: url + 'save',
        method: 'post',
        data,
    })
}

export function grantRegister(userId: number) {
    return createAxios({
        url: url + 'grant',
        method: 'post',
        data: { user_id: userId },
    })
}
