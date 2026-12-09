-- 第10批：空投盲盒资格（对齐 houtai v4 空投对象类型规格）
-- 空投任务支持 target_type=2（盲盒）：发放的是开盒资格，
-- 撤销/回收后盲盒 airdropped 独立账即时回补，支持补发差额

-- 空投任务表：对象类型 + 盲盒ID
ALTER TABLE `ba_nft_airdrop`
    ADD COLUMN `target_type` tinyint unsigned NOT NULL DEFAULT 1 COMMENT '对象类型:1=藏品,2=盲盒' AFTER `title`,
    ADD COLUMN `blindbox_id` int unsigned NOT NULL DEFAULT 0 COMMENT '盲盒ID(target_type=2)' AFTER `collection_id`;

-- 空投明细表：逐条记录对象类型（对账基础；target_type=2 时 user_collection_id=0，开盒消费后 status=used）
ALTER TABLE `ba_nft_airdrop_log`
    ADD COLUMN `target_type` tinyint unsigned NOT NULL DEFAULT 1 COMMENT '对象类型:1=藏品,2=盲盒' AFTER `airdrop_id`,
    ADD COLUMN `blindbox_id` int unsigned NOT NULL DEFAULT 0 COMMENT '盲盒ID(target_type=2)' AFTER `user_collection_id`,
    ADD INDEX `idx_blindbox_status` (`blindbox_id`, `status`);
