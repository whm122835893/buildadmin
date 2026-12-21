import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Activity/'

export function getActivityList() {
    return createAxios({
        url: url + 'index',
        method: 'get',
    })
}

export function toggleActivity(type: string, status: number, id = 0) {
    return createAxios({
        url: url + 'toggle',
        method: 'post',
        data: { type, status, id },
    })
}

export function modToggle(name: string) {
    return createAxios({
        url: url + 'modToggle',
        method: 'post',
        data: { name },
    })
}
