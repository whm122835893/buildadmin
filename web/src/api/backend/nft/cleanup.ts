import createAxios from '/@/utils/axios'

// 各清理分组数据统计
export const getCleanupStats = () => {
    return createAxios({
        url: '/admin/nft.Cleanup/index',
        method: 'get',
    })
}

// 发送数据清理短信验证码（5 分钟有效）
export const sendCleanupCode = () => {
    return createAxios({
        url: '/admin/nft.Cleanup/sendcode',
        method: 'post',
    })
}

// 清空指定分组（4 步确认：confirm=清空 + password + sms_code + double_confirm=确认清空）
export const cleanGroup = (group: string, confirm: string, password: string, smsCode: string, doubleConfirm: string) => {
    return createAxios(
        {
            url: '/admin/nft.Cleanup/clean',
            method: 'post',
            data: { group, confirm, password, sms_code: smsCode, double_confirm: doubleConfirm },
        },
        {
            showSuccessMessage: false,
        }
    )
}
