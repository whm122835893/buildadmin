-- 第 13 批：平台效率（回收站 + CSV 导出 + 活动总开关 + 短信配置 + 主题色 + 用户管理补齐 + 协议历史版本 + 转赠撤销）
-- 2026-11-12

-- 1) 回收站（软删除统一恢复/彻底删除）
CREATE TABLE IF NOT EXISTS `ba_nft_trash` (
    `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
    `trash_type` varchar(30) NOT NULL DEFAULT '' COMMENT '类型:user/order/collection/category/notice/lottery/wheel/airdrop/whitelist/roster',
    `type_name` varchar(50) NOT NULL DEFAULT '' COMMENT '类型中文名',
    `ref_table` varchar(64) NOT NULL DEFAULT '' COMMENT '来源表名（不含前缀）',
    `ref_id` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '原记录ID',
    `name` varchar(255) NOT NULL DEFAULT '' COMMENT '记录名称（恢复冲突提示用）',
    `payload` mediumtext COMMENT '行数据快照 JSON（恢复时回插）',
    `admin_id` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '删除人ID',
    `admin_name` varchar(50) NOT NULL DEFAULT '' COMMENT '删除人',
    `deleted_at` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '删除时间',
    PRIMARY KEY (`id`),
    KEY `idx_type_ref` (`trash_type`,`ref_id`),
    KEY `idx_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='回收站（软删除）';

-- 2) 协议历史版本
CREATE TABLE IF NOT EXISTS `ba_nft_agreement_history` (
    `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
    `agreement_id` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '协议ID',
    `version` varchar(20) NOT NULL DEFAULT '' COMMENT '版本号（编辑前快照）',
    `content` mediumtext COMMENT '协议内容（编辑前快照）',
    `note` varchar(255) NOT NULL DEFAULT '' COMMENT '变更说明',
    `editor` varchar(50) NOT NULL DEFAULT '' COMMENT '操作人',
    `createtime` bigint(20) unsigned NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_agreement` (`agreement_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='协议历史版本';

-- 3) 转赠撤销支持
ALTER TABLE `ba_nft_transfer`
    MODIFY COLUMN `status` enum('pending','success','rejected','cancelled','revoked') NOT NULL DEFAULT 'pending' COMMENT '转赠状态:pending=待处理,success=转赠成功,rejected=已拒绝,cancelled=已取消,revoked=已撤销',
    ADD COLUMN `revoke_reason` varchar(255) NOT NULL DEFAULT '' COMMENT '撤销原因（审计）' AFTER `chain_tx_hash`;

-- 4) 运营参数种子：活动模块总开关 ×5 + C 端主题色
INSERT IGNORE INTO `ba_nft_setting` (`name`, `group`, `title`, `value`, `createtime`, `updatetime`) VALUES
('mod_invite',  'activity', '邀请模块总开关(1开/0关)', '1', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('mod_checkin', 'activity', '签到模块总开关(1开/0关)', '1', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('mod_register','activity', '注册模块总开关(1开/0关)', '1', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('mod_lottery', 'activity', '抽奖模块总开关(1开/0关)', '1', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('mod_merge',   'activity', '合成模块总开关(1开/0关)', '1', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('theme_color', 'brand',    'C端主题色(#RRGGBB)',       '#4a8ff7', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 5) 第三方渠道表注释补充 sms 类别
ALTER TABLE `ba_nft_thirdparty`
    MODIFY COLUMN `channel` varchar(20) NOT NULL DEFAULT 'pay' COMMENT '渠道类别:pay=支付,sms=短信';

-- 6) 菜单与按钮权限（回收站 / 用户管理补齐 / 导出 / 总开关 / 短信 / 转赠撤销 / 协议版本）
SET @nft_root := (SELECT `id` FROM `ba_admin_rule` WHERE `path` = 'nft/dashboard' AND `pid` = 0 LIMIT 1);

-- 6.1 回收站页面（挂数字藏品根菜单）
INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
VALUES ('menu','回收站','nft/trash','nft/trash','trash2','tab','','/src/views/backend/nft/trash/index.vue','1','none',91,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());
SET @trash_id := LAST_INSERT_ID();
INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
VALUES ('button','恢复','nft/trash/restore',''','','link','','','0','none',@trash_id,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','彻底删除','nft/trash/purge',''','','link','','','0','none',@trash_id,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','清空回收站','nft/trash/clear',''','','link','','','0','none',@trash_id,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

-- 6.2 用户管理补齐按钮
INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
VALUES ('button','重置密码','nft/user/resetpwd','','','link','','','0','none',208,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','强制下线','nft/user/kick','','','link','','','0','none',208,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','导出会员','nft/user/export','','','link','','','0','none',208,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

-- 6.3 导出按钮（订单 / 持仓 / 白名单）
INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
VALUES ('button','导出订单','nft/order/export','','','link','','','0','none',121,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','导出持仓','nft/usercollection/export','','','link','','','0','none',117,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','导出白名单','nft/whitelist/export','','','link','','','0','none',160,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

-- 6.4 活动总开关 / 短信 / 转赠撤销 / 协议版本按钮
INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
VALUES ('button','模块总开关','nft/activity/modToggle','','','link','','','0','none',202,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','保存短信配置','nft/thirdparty/smsSave','','','link','','','0','none',213,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','发送测试短信','nft/thirdparty/sendTest','','','link','','','0','none',213,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','撤销转赠','nft/transfer/revoke','','','link','','','0','none',166,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','版本记录','nft/agreement/history','','','link','','','0','none',212,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());
