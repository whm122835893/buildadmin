import createAxios from '/@/utils/axios'

/**
 * 通用 CSV 导出下载（后端 exportCsv 流式输出，BOM 头）
 * @param apiBase 控制器 API 前缀，如 /admin/nft.User/
 * @param method  导出方法名（默认 export）
 * @param params  筛选参数
 * @param filename 下载文件名（不含扩展名与日期，自动追加 _YYYYMMDD.csv）
 */
export function downloadCsv(apiBase: string, method = 'export', params: Record<string, any> = {}, filename = '导出数据') {
    const date = new Date()
    const ymd = `${date.getFullYear()}${String(date.getMonth() + 1).padStart(2, '0')}${String(date.getDate()).padStart(2, '0')}`
    return createAxios({
        url: apiBase + method,
        method: 'get',
        params,
        responseType: 'blob',
    }).then((res: any) => {
        const blob = res instanceof Blob ? res : new Blob([res], { type: 'text/csv;charset=utf-8' })
        const a = document.createElement('a')
        a.href = URL.createObjectURL(blob)
        a.download = `${filename}_${ymd}.csv`
        document.body.appendChild(a)
        a.click()
        a.remove()
        URL.revokeObjectURL(a.href)
        return true
    })
}
