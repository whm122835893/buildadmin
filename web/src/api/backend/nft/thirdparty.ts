import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Thirdparty/'

export function getSmsConfig() {
    return createAxios({
        url: url + 'sms',
        method: 'get',
    })
}

export function saveSmsConfig(enabled: number, items: any[]) {
    return createAxios({
        url: url + 'smsSave',
        method: 'post',
        data: { enabled, items },
    })
}

export function sendSmsTest(mobile: string) {
    return createAxios({
        url: url + 'sendTest',
        method: 'post',
        data: { mobile },
    })
}
