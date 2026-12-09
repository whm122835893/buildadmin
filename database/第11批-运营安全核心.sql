-- 第 11 批：运营安全核心（持仓回收体系 + 空投按用户回收 + 数据清理强化）
-- 2026-11-11

-- 1) 持仓软回收：status 扩展 recycled + 回收信息快照
ALTER TABLE `ba_nft_user_collection`
    MODIFY COLUMN `status` enum('normal','locked','burned','transferred','recycled') NOT NULL DEFAULT 'normal' COMMENT '状态:normal=正常,locked=锁定,burned=已销毁,transferred=已转移,recycled=已回收',
    ADD COLUMN `recycle_reason` varchar(50) NOT NULL DEFAULT '' COMMENT '回收原因（4类枚举）' AFTER `status`,
    ADD COLUMN `recycle_note` varchar(255) NOT NULL DEFAULT '' COMMENT '回收补充备注' AFTER `recycle_reason`,
    ADD COLUMN `recycle_admin` varchar(50) NOT NULL DEFAULT '' COMMENT '执行回收管理员' AFTER `recycle_note`,
    ADD COLUMN `recycle_time` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '回收时间' AFTER `recycle_admin`,
    ADD INDEX `idx_status_collection` (`status`, `collection_id`);

-- 2) 数据清理备份编号登记表（TRUNCATE 前记录行数快照，供审计追溯）
CREATE TABLE IF NOT EXISTS `ba_nft_cleanup_backup` (
    `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
    `backup_no` varchar(32) NOT NULL DEFAULT '' COMMENT '备份编号 BK+时间戳',
    `admin_id` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '执行管理员',
    `admin_name` varchar(50) NOT NULL DEFAULT '' COMMENT '管理员名',
    `groups` varchar(100) NOT NULL DEFAULT '' COMMENT '清理分组',
    `counts` text COMMENT '各表行数快照 JSON',
    `createtime` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '执行时间',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_backup_no` (`backup_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='数据清理备份登记';
