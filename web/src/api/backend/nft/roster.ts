import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Roster/'

// 预览圈人（不落库）
export const estimateRoster = (condType: number, params: any) => {
    return createAxios({
        url: '/admin/nft.Roster/estimate',
        method: 'post',
        data: { cond_type: condType, params },
    })
}

// 生成名单（快照冻结）
export const createRoster = (name: string, condType: number, params: any) => {
    return createAxios(
        {
            url: '/admin/nft.Roster/create',
            method: 'post',
            data: { name, cond_type: condType, params },
        },
        {
            showSuccessMessage: true,
        }
    )
}

// 名单用户明细（分页）
export const rosterUsers = (id: number, page = 1, limit = 20) => {
    return createAxios({
        url: '/admin/nft.Roster/users',
        method: 'get',
        params: { id, page, limit },
    })
}

// 名单下拉选项（供空投/白名单引用）
export const rosterOptions = () => {
    return createAxios({
        url: '/admin/nft.Roster/options',
        method: 'get',
    })
}
