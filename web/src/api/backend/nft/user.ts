import createAxios from '/@/utils/axios'

export const url = '/admin/nft.User/'

export function getUserList(params: { keyword?: string; status?: number; page?: number; limit?: number }) {
    return createAxios({
        url: url + 'index',
        method: 'get',
        params,
    })
}

export function getUserDetail(id: number) {
    return createAxios({
        url: url + 'detail',
        method: 'get',
        params: { id },
    })
}

export function setUserStatus(id: number, status: number) {
    return createAxios({
        url: url + 'status',
        method: 'post',
        data: { id, status },
    })
}

export function addUser(data: { nickname: string; username: string; mobile?: string; email?: string; tags?: string; status?: number }) {
    return createAxios({
        url: url + 'add',
        method: 'post',
        data,
    })
}

export function adjustWallet(id: number, amount: number, remark: string) {
    return createAxios({
        url: url + 'adjust',
        method: 'post',
        data: { id, amount, remark },
    })
}

export function resetUserPwd(id: number, password: string) {
    return createAxios({
        url: url + 'resetpwd',
        method: 'post',
        data: { id, password },
    })
}

export function kickUser(id: number) {
    return createAxios({
        url: url + 'kick',
        method: 'post',
        data: { id },
    })
}

export function delUsers(ids: number[]) {
    return createAxios({
        url: url + 'del',
        method: 'post',
        data: { ids },
    })
}
