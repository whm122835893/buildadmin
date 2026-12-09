import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Trash/'

export function getTrashList(params: { type?: string; keyword?: string; page?: number; limit?: number }) {
    return createAxios({
        url: url + 'index',
        method: 'get',
        params,
    })
}

export function restoreTrash(id: number) {
    return createAxios({
        url: url + 'restore',
        method: 'post',
        data: { id },
    })
}

export function purgeTrash(id: number) {
    return createAxios({
        url: url + 'purge',
        method: 'post',
        data: { id },
    })
}

export function clearTrash(confirm: string) {
    return createAxios({
        url: url + 'clear',
        method: 'post',
        data: { confirm },
    })
}
