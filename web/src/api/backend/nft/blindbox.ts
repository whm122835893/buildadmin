import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Blindbox/'

/**
 * 盲盒分页列表（含奖池快照与剩余可投）
 */
export function blindboxList(params: { status?: number; keyword?: string; page?: number; limit?: number }) {
    return createAxios({
        url: url + 'index',
        method: 'get',
        params,
    })
}

/**
 * 添加/编辑盲盒（含奖池，概率总和必须等于 100%）
 */
export function blindboxSave(data: {
    id?: number
    name: string
    price: number
    total_supply: number
    limit_per_user?: number
    description?: string
    rule_text?: string
    prizes: { collection_id: number; probability: number; quantity: number }[]
}) {
    return createAxios({
        url: url + 'save',
        method: 'post',
        data,
    })
}

/**
 * 上架/停售
 */
export function blindboxToggle(id: number, status: number) {
    return createAxios({
        url: url + 'toggle',
        method: 'post',
        data: { id, status },
    })
}

/**
 * 开盒记录
 */
export function blindboxRecords(params: { box_id?: number; user_id?: number; keyword?: string; page?: number; limit?: number }) {
    return createAxios({
        url: url + 'records',
        method: 'get',
        params,
    })
}

/**
 * 代开盒（购买 1 份并立即开盒）
 */
export function blindboxOpen(data: { box_id: number; user_id: number }) {
    return createAxios({
        url: url + 'open',
        method: 'post',
        data,
    })
}

/**
 * 会话内远程用户搜索（代开盒选人）
 */
export function searchUsers(keyword: string) {
    return createAxios({
        url: '/admin/nft.User/index',
        method: 'get',
        params: { keyword, limit: 20 },
    })
}
