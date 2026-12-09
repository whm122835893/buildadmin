-- =============================================================
-- 第14批：实名与链管理 + 配色增强 + Excel批量导入
-- 对齐 houtai 11-12~11-18 更新（e563fae / 8a18e94 / 528721e / 522d662）
-- 日期：2026-11-18
-- =============================================================

-- 1. 实名认证表：补录来源 / 审核留痕
ALTER TABLE `ba_nft_kyc`
    ADD COLUMN `source` tinyint NOT NULL DEFAULT 1 COMMENT '1用户提交 2后台补录' AFTER `idcard_back`,
    ADD COLUMN `audit_mode` varchar(16) NOT NULL DEFAULT '' COMMENT '审核方式 manual/auto/third' AFTER `source`,
    ADD COLUMN `audit_uid` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '审核管理员ID(0=系统自动)' AFTER `audit_mode`;

-- 2. 用户表：实名生效字段（审核通过回写）
ALTER TABLE `ba_user`
    ADD COLUMN `real_name` varchar(50) NOT NULL DEFAULT '' COMMENT '实名姓名' AFTER `motto`,
    ADD COLUMN `idcard` varchar(64) NOT NULL DEFAULT '' COMMENT '实名身份证号' AFTER `real_name`;

-- 3. 链上记录表：业务单据定位（供补录/审计）
ALTER TABLE `ba_nft_chain_log`
    ADD COLUMN `biz_id` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '业务单据ID' AFTER `type`;

-- 4. 运营参数种子：实名认证组
INSERT INTO `ba_nft_setting` (`name`,`group`,`title`,`value`,`createtime`,`updatetime`)
VALUES
('kyc_mode','kyc','审核模式(manual=人工审核/auto=自动通过/third=第三方接口)','manual',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
('kyc_check_dup','kyc','身份证占用查重(1=同一证件仅可绑定一个账号)','1',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
('kyc_block_trade','kyc','未实名禁交易(1=下单/撮合/转赠需先实名)','0',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
('kyc_third_url','kyc','第三方实名接口地址(POST JSON)','',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
('kyc_third_key','kyc','第三方实名接口密钥','',UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

-- 5. 运营参数种子：区块链组
INSERT INTO `ba_nft_setting` (`name`,`group`,`title`,`value`,`createtime`,`updatetime`)
VALUES
('chain_enabled','chain','上链开关(1=业务单据生成上链记录)','1',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
('chain_name','chain','链名称(如:长安链/FabricBFT/BSN)','',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
('chain_net','chain','网络环境(main=主网/test=测试网)','test',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
('chain_rpc','chain','节点 RPC 地址','',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
('chain_contract','chain','合约地址/链码名称','',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
('chain_scan','chain','区块链浏览器地址(记录页拼接哈希跳转)','',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
('chain_platform_wallet','chain','平台钱包地址','',UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

-- 6. 运营参数种子：配色模式（brand 组，随 index 一起返回）
INSERT INTO `ba_nft_setting` (`name`,`group`,`title`,`value`,`createtime`,`updatetime`)
VALUES
('theme_mode','brand','后台配色模式(sync_c=同步C端主色/custom=自主配色)','sync_c',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
('theme_page_color','brand','自主配色-页面主色(空=跟随C端)','',UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
('theme_side_color','brand','自主配色-侧边栏色(空=跟随页面主色)','',UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

-- 7. 菜单按钮权限
INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
VALUES ('button','审核设置','nft/kyc/cfg','','','link','','','0','none',157,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','后台补录','nft/kyc/add','','','link','','','0','none',157,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','导出认证','nft/kyc/export','','','link','','','0','none',157,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
VALUES ('button','保存链配置','nft/chain/config','','','link','','','0','none',142,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','补录哈希','nft/chain/record','','','link','','','0','none',142,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','上链统计','nft/chain/stats','','','link','','','0','none',142,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
VALUES ('button','批量导入藏品','nft/collection/import','','','link','','','0','none',108,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
VALUES ('button','批量导入会员','nft/user/import','','','link','','','0','none',208,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

-- 第15批：藏品停止发售按钮权限
INSERT INTO ba_admin_rule (type, title, name, path, icon, menu_type, url, component, pid, keepalive)
SELECT 2, '停止发售', 'nft/collection/soldout', '', '', NULL, '', '', 108, NULL
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_admin_rule WHERE name='nft/collection/soldout') t);
