import createAxios from '/@/utils/axios'

export const url = '/admin/nft.AirdropLog/'

// 按用户回收（明细级）：仅可回收「成功发放且未使用」的记录
export const revokeAirdropUser = (logIds: number[]) => {
    return createAxios(
        {
            url: '/admin/nft.Airdrop/revokeUser',
            method: 'post',
            data: { log_ids: logIds },
        },
        {
            showSuccessMessage: true,
        }
    )
}
