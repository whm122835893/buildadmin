-- ============================================================
-- 第 9 批：盲盒（对齐 houtai blindbox / blindbox_prize / blindbox_record）
-- 差异点：金额单位统一为「元」（decimal(10,2)，houtai 为分）
--         概率统一为「百分比」decimal(7,4)（0.0001~100，houtai UI 同口径）
-- ============================================================

CREATE TABLE IF NOT EXISTS `ba_nft_blindbox` (
  `id` int unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '盲盒名称',
  `cover` varchar(255) NOT NULL DEFAULT '' COMMENT '封面图',
  `description` varchar(500) NOT NULL DEFAULT '' COMMENT '描述',
  `price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '售价(元)',
  `total_supply` int unsigned NOT NULL DEFAULT 0 COMMENT '发行总量',
  `sold_count` int unsigned NOT NULL DEFAULT 0 COMMENT '已售数量',
  `airdropped` int unsigned NOT NULL DEFAULT 0 COMMENT '已空投数量(独立账,不吃藏品库存池)',
  `limit_per_user` int unsigned NOT NULL DEFAULT 1 COMMENT '每人限购',
  `rule_text` text NULL COMMENT '玩法规则(纯文本)',
  `status` tinyint unsigned NOT NULL DEFAULT 0 COMMENT '状态:0=下架,1=上架',
  `admin_id` int unsigned NOT NULL DEFAULT 0 COMMENT '创建管理员',
  `createtime` bigint NULL DEFAULT NULL COMMENT '创建时间',
  `updatetime` bigint NULL DEFAULT NULL COMMENT '更新时间',
  `is_deleted` tinyint unsigned NOT NULL DEFAULT 0 COMMENT '软删:0=否,1=是',
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`,`is_deleted`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='盲盒表';

CREATE TABLE IF NOT EXISTS `ba_nft_blindbox_prize` (
  `id` int unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `box_id` int unsigned NOT NULL DEFAULT 0 COMMENT '盲盒ID',
  `collection_id` int unsigned NOT NULL DEFAULT 0 COMMENT '藏品ID(开盒库存不足自动降级为空盒)',
  `name` varchar(150) NOT NULL DEFAULT '' COMMENT '奖品名称快照',
  `probability` decimal(7,4) NOT NULL DEFAULT 0.0000 COMMENT '概率(百分比,0.0001~100,总和必须等于100)',
  `quantity` int unsigned NOT NULL DEFAULT 0 COMMENT '投放份数',
  `sent` int unsigned NOT NULL DEFAULT 0 COMMENT '已开出',
  `status` tinyint unsigned NOT NULL DEFAULT 1 COMMENT '状态:0=停用,1=启用',
  `createtime` bigint NULL DEFAULT NULL COMMENT '创建时间',
  `updatetime` bigint NULL DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_box_id` (`box_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='盲盒奖池表';

CREATE TABLE IF NOT EXISTS `ba_nft_blindbox_record` (
  `id` int unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `box_id` int unsigned NOT NULL DEFAULT 0 COMMENT '盲盒ID',
  `user_id` int unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `order_id` int unsigned NOT NULL DEFAULT 0 COMMENT '关联订单ID(C端购买时回填)',
  `prize_id` int unsigned NOT NULL DEFAULT 0 COMMENT '奖池条目ID(空盒=0)',
  `collection_id` int unsigned NOT NULL DEFAULT 0 COMMENT '开出藏品ID(0=空盒)',
  `prize_name` varchar(150) NOT NULL DEFAULT '' COMMENT '奖品名称快照(空盒示例:空盒(库存降级))',
  `hold_id` int unsigned NOT NULL DEFAULT 0 COMMENT '开出的持仓ID(空盒=0)',
  `is_degraded` tinyint unsigned NOT NULL DEFAULT 0 COMMENT '是否降级空盒:0=否,1=是(奖品库存不足自动降级)',
  `createtime` bigint NULL DEFAULT NULL COMMENT '开盒时间',
  PRIMARY KEY (`id`),
  KEY `idx_box_id` (`box_id`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='盲盒开盒记录表';
