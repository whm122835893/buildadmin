-- 第 12 批：圈人与效率（名单管理 + 空投 12 种规则 + 白名单补齐）
-- 2026-11-12

-- 1) 名单管理（人群快照，生成即冻结）
CREATE TABLE IF NOT EXISTS `ba_nft_roster` (
    `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
    `name` varchar(100) NOT NULL DEFAULT '' COMMENT '名单名称',
    `cond_type` tinyint(3) unsigned NOT NULL DEFAULT 1 COMMENT '圈人条件:1=按签到,2=持仓指定藏品,3=注册用户,4=邀请好友,5=手动导入',
    `cond_params` text COMMENT '圈人参数 JSON',
    `cond_desc` varchar(500) NOT NULL DEFAULT '' COMMENT '条件摘要',
    `user_ids` mediumtext COMMENT '命中用户ID快照（逗号分隔，生成即冻结）',
    `user_count` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '命中人数',
    `referenced` tinyint(1) unsigned NOT NULL DEFAULT 0 COMMENT '是否被引用（空投/白名单）',
    `admin_name` varchar(50) NOT NULL DEFAULT '' COMMENT '生成人',
    `createtime` int(10) unsigned NOT NULL DEFAULT 0,
    `updatetime` int(10) unsigned NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_cond_type` (`cond_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='名单管理（人群快照）';

-- 2) 空投规则类型扩展（12 种定向规则；0=旧版 condition_type 口径）
ALTER TABLE `ba_nft_airdrop`
    ADD COLUMN `rule_type` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT '规则类型:1=指定用户,2=全部用户,3=按邀请数,4=持有藏品,5=持仓门槛,6=白名单,7=按消费,8=老用户,9=随机抽样,10=按标签,11=邀请排行,13=按名单,0=旧版condition_type' AFTER `condition_value`,
    ADD COLUMN `rule_value` varchar(500) NOT NULL DEFAULT '' COMMENT '规则参数（随类型而定）' AFTER `rule_type`;

-- 3) 白名单补齐（限购份数 + 有效期）
ALTER TABLE `ba_nft_whitelist`
    ADD COLUMN `max_qty` int(10) unsigned NOT NULL DEFAULT 1 COMMENT '限购份数' AFTER `collection_id`,
    ADD COLUMN `expires` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '有效期（0=长期）' AFTER `max_qty`;
