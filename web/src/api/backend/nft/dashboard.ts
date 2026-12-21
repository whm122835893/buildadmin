import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Dashboard/'

export function stats(params?: anyObj) {
    return createAxios({
        url: url + 'stats',
        method: 'get',
        params,
    })
}

export function trend(params?: anyObj) {
    return createAxios({
        url: url + 'trend',
        method: 'get',
        params,
    })
}

export function status() {
    return createAxios({
        url: url + 'status',
        method: 'get',
    })
}

export function recent() {
    return createAxios({
        url: url + 'recent',
        method: 'get',
    })
}

export function tracking() {
    return createAxios({
        url: url + 'tracking',
        method: 'get',
    })
}
