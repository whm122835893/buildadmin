import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Lottery/'

/**
 * 抽签码分页
 */
export function lotteryCodes(params: { lottery_id?: number; source?: number; status?: number; keyword?: string; page?: number; limit?: number }) {
    return createAxios({
        url: url + 'codes',
        method: 'get',
        params,
    })
}

/**
 * 后台手动发码
 */
export function grantCodes(data: { lottery_id: number; user_ids: number[]; num?: number; remark?: string }) {
    return createAxios({
        url: url + 'grantcodes',
        method: 'post',
        data,
    })
}

/**
 * 邀请得码（按邀请关系批量发码）
 */
export function inviteCodes(data: { lottery_id: number; invite_per?: number; invite_cap?: number; only_new?: number }) {
    return createAxios({
        url: url + 'invitecodes',
        method: 'post',
        data,
    })
}

/**
 * 作废抽签码
 */
export function revokeCode(ids: number[]) {
    return createAxios({
        url: url + 'revokecode',
        method: 'post',
        data: { ids },
    })
}

/**
 * 会话内远程用户搜索（发码选人）
 */
export function searchUsers(keyword: string) {
    return createAxios({
        url: '/admin/nft.User/index',
        method: 'get',
        params: { keyword, limit: 20 },
    })
}
