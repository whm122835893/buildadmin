import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Wheel/'

export function getPrizes(activityId: number) {
    return createAxios({
        url: url + 'prizes',
        method: 'get',
        params: { activity_id: activityId },
    })
}

export function savePrizes(activityId: number, prizes: any) {
    return createAxios({
        url: url + 'prizes',
        method: 'post',
        data: { activity_id: activityId, prizes },
    })
}

export function drawWheel(userId: number, activityId: number) {
    return createAxios({
        url: url + 'draw',
        method: 'post',
        data: { user_id: userId, activity_id: activityId },
    })
}

export function grantChance(userId: number, num: number, activityId = 0, remark = '') {
    return createAxios({
        url: url + 'grant',
        method: 'post',
        data: { user_id: userId, activity_id: activityId, num, remark },
    })
}
