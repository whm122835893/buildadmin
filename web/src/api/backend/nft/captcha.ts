import createAxios from '/@/utils/axios'

export const url = '/admin/nft.Captcha/'

// 配置读取（场景开关 + 验证形式）
export const getCaptchaConfig = () => {
    return createAxios({
        url: '/admin/nft.Captcha/index',
        method: 'get',
    })
}

// 配置保存（POST data: {name: value, ...}）
export const saveCaptchaConfig = (data: Record<string, any>) => {
    return createAxios(
        {
            url: '/admin/nft.Captcha/cfg',
            method: 'post',
            data: { data },
        },
        {
            showSuccessMessage: true,
        }
    )
}
