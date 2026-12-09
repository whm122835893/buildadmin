-- ============================================================
-- 第 16 批：验证码中心 + C端首页金刚区 + 公告分类 + 空投尾号规则
--          + 名单手机尾号圈人 + 改密旧密码 + 寄售手续费迁移
-- 对齐 houtai：d14c9c1 / e4f3b7a / 8fd3dcf / 2071b6b / 6a0df6b / 7a84e87
-- 日期：2026-11-27
-- ============================================================

-- 1) 验证码中心：分场景独立开关（存 ba_config captcha 组，get_sys_config 直接可读且写后自动清缓存）
--    全部默认关闭：开启后才会对对应场景生效（后台可随时切换）
INSERT INTO `ba_config` (`name`,`group`,`title`,`tip`,`type`,`value`,`content`,`rule`,`extend`,`allow_del`,`weigh`)
SELECT * FROM (SELECT
  'captcha_admin_login'   AS name,'captcha' AS `group`,'后台管理员登录验证码' AS title,'开启后管理员登录需先通过点选式验证码' AS tip,'switch' AS type,'0' AS value,'0:关闭,1:开启' AS content,'' AS rule,'' AS extend,0 AS allow_del,0 AS weigh) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_config WHERE name='captcha_admin_login') x);
INSERT INTO `ba_config` (`name`,`group`,`title`,`tip`,`type`,`value`,`content`,`rule`,`extend`,`allow_del`,`weigh`)
SELECT * FROM (SELECT
  'captcha_user_login'    AS name,'captcha' AS `group`,'C端会员登录验证码' AS title,'开启后 C 端登录接口需携带验证码参数' AS tip,'switch' AS type,'0' AS value,'0:关闭,1:开启' AS content,'' AS rule,'' AS extend,0 AS allow_del,0 AS weigh) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_config WHERE name='captcha_user_login') x);
INSERT INTO `ba_config` (`name`,`group`,`title`,`tip`,`type`,`value`,`content`,`rule`,`extend`,`allow_del`,`weigh`)
SELECT * FROM (SELECT
  'captcha_user_register' AS name,'captcha' AS `group`,'C端会员注册验证码' AS title,'开启后 C 端注册接口需先通过验证码' AS tip,'switch' AS type,'0' AS value,'0:关闭,1:开启' AS content,'' AS rule,'' AS extend,0 AS allow_del,0 AS weigh) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_config WHERE name='captcha_user_register') x);
INSERT INTO `ba_config` (`name`,`group`,`title`,`tip`,`type`,`value`,`content`,`rule`,`extend`,`allow_del`,`weigh`)
SELECT * FROM (SELECT
  'captcha_ems_send'      AS name,'captcha' AS `group`,'短信/邮件验证码前置验证' AS title,'开启后发送短信/邮件验证码前需先通过点选式验证码' AS tip,'switch' AS type,'0' AS value,'0:关闭,1:开启' AS content,'' AS rule,'' AS extend,0 AS allow_del,0 AS weigh) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_config WHERE name='captcha_ems_send') x);
INSERT INTO `ba_config` (`name`,`group`,`title`,`tip`,`type`,`value`,`content`,`rule`,`extend`,`allow_del`,`weigh`)
SELECT * FROM (SELECT
  'captcha_mode'          AS name,'captcha' AS `group`,'验证码形式' AS title,'click=点选式（点对文字） graphic=字符图形（4位数字）' AS tip,'radio' AS type,'click' AS value,'click:点选式,graphic:字符图形' AS content,'' AS rule,'' AS extend,0 AS allow_del,0 AS weigh) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_config WHERE name='captcha_mode') x);

-- 2) C端首页金刚区
CREATE TABLE IF NOT EXISTS `ba_home_kingkong` (
  `id` int unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `title` varchar(50) NOT NULL DEFAULT '' COMMENT '入口名称',
  `icon` varchar(255) NOT NULL DEFAULT '' COMMENT '自定义图标(附件URL,空=内置SVG)',
  `icon_key` varchar(50) NOT NULL DEFAULT 'market' COMMENT '内置图标键(market/transfer/invite/checkin/lottery/synthesis/blindbox/collection/profile/rank/wallet/swap)',
  `link_type` varchar(20) NOT NULL DEFAULT 'page' COMMENT '跳转类型:page=站内页面,url=外部链接,none=无',
  `link_value` varchar(255) NOT NULL DEFAULT '' COMMENT '页面标识或链接',
  `badge_type` varchar(20) NOT NULL DEFAULT 'none' COMMENT '角标:none=无,dot=红点,num=数字',
  `badge_value` int NOT NULL DEFAULT 0 COMMENT '角标数字(badge_type=num时)',
  `platform` varchar(20) NOT NULL DEFAULT 'all' COMMENT '适用端:all=全部,h5=网页端,mp=小程序,app=APP',
  `weigh` int NOT NULL DEFAULT 0 COMMENT '排序(越大越前)',
  `status` tinyint unsigned NOT NULL DEFAULT 1 COMMENT '状态:0=隐藏,1=显示',
  `createtime` bigint NULL DEFAULT NULL COMMENT '创建时间',
  `updatetime` bigint NULL DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_status_plat` (`status`,`platform`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='C端首页金刚区';

INSERT INTO `ba_home_kingkong` (`title`,`icon`,`icon_key`,`link_type`,`link_value`,`badge_type`,`badge_value`,`platform`,`weigh`,`status`,`createtime`,`updatetime`)
SELECT * FROM (SELECT '市场' AS title,'' AS icon,'market' AS icon_key,'page' AS link_type,'market' AS link_value,'none' AS badge_type,0 AS badge_value,'all' AS platform,90 AS weigh,1 AS status,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_home_kingkong WHERE title='市场') x);
INSERT INTO `ba_home_kingkong` (`title`,`icon`,`icon_key`,`link_type`,`link_value`,`badge_type`,`badge_value`,`platform`,`weigh`,`status`,`createtime`,`updatetime`)
SELECT * FROM (SELECT '转赠' AS title,'' AS icon,'transfer' AS icon_key,'page' AS link_type,'transfer' AS link_value,'none' AS badge_type,0 AS badge_value,'all' AS platform,80 AS weigh,1 AS status,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_home_kingkong WHERE title='转赠') x);
INSERT INTO `ba_home_kingkong` (`title`,`icon`,`icon_key`,`link_type`,`link_value`,`badge_type`,`badge_value`,`platform`,`weigh`,`status`,`createtime`,`updatetime`)
SELECT * FROM (SELECT '邀请' AS title,'' AS icon,'invite' AS icon_key,'page' AS link_type,'invite' AS link_value,'none' AS badge_type,0 AS badge_value,'all' AS platform,70 AS weigh,1 AS status,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_home_kingkong WHERE title='邀请') x);
INSERT INTO `ba_home_kingkong` (`title`,`icon`,`icon_key`,`link_type`,`link_value`,`badge_type`,`badge_value`,`platform`,`weigh`,`status`,`createtime`,`updatetime`)
SELECT * FROM (SELECT '签到' AS title,'' AS icon,'checkin' AS icon_key,'page' AS link_type,'checkin' AS link_value,'none' AS badge_type,0 AS badge_value,'all' AS platform,60 AS weigh,1 AS status,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_home_kingkong WHERE title='签到') x);
INSERT INTO `ba_home_kingkong` (`title`,`icon`,`icon_key`,`link_type`,`link_value`,`badge_type`,`badge_value`,`platform`,`weigh`,`status`,`createtime`,`updatetime`)
SELECT * FROM (SELECT '抽奖' AS title,'' AS icon,'lottery' AS icon_key,'page' AS link_type,'lottery' AS link_value,'none' AS badge_type,0 AS badge_value,'all' AS platform,50 AS weigh,1 AS status,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_home_kingkong WHERE title='抽奖') x);
INSERT INTO `ba_home_kingkong` (`title`,`icon`,`icon_key`,`link_type`,`link_value`,`badge_type`,`badge_value`,`platform`,`weigh`,`status`,`createtime`,`updatetime`)
SELECT * FROM (SELECT '合成' AS title,'' AS icon,'synthesis' AS icon_key,'page' AS link_type,'synthesis' AS link_value,'none' AS badge_type,0 AS badge_value,'all' AS platform,40 AS weigh,1 AS status,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_home_kingkong WHERE title='合成') x);
INSERT INTO `ba_home_kingkong` (`title`,`icon`,`icon_key`,`link_type`,`link_value`,`badge_type`,`badge_value`,`platform`,`weigh`,`status`,`createtime`,`updatetime`)
SELECT * FROM (SELECT '盲盒' AS title,'' AS icon,'blindbox' AS icon_key,'page' AS link_type,'blindbox' AS link_value,'none' AS badge_type,0 AS badge_value,'all' AS platform,30 AS weigh,1 AS status,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_home_kingkong WHERE title='盲盒') x);
INSERT INTO `ba_home_kingkong` (`title`,`icon`,`icon_key`,`link_type`,`link_value`,`badge_type`,`badge_value`,`platform`,`weigh`,`status`,`createtime`,`updatetime`)
SELECT * FROM (SELECT '个人中心' AS title,'' AS icon,'profile' AS icon_key,'page' AS link_type,'profile' AS link_value,'none' AS badge_type,0 AS badge_value,'all' AS platform,20 AS weigh,1 AS status,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_home_kingkong WHERE title='个人中心') x);

-- 3) C端装修参数（brand 组：NftHome 配置接口读取）
INSERT INTO `ba_nft_setting` (`group`,`name`,`title`,`value`,`createtime`,`updatetime`)
SELECT * FROM (SELECT 'brand' AS `group`,'site_bg_mode' AS name,'C端背景模式(light=浅色/dark=深色/system=跟随系统)' AS title,'light' AS value,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_nft_setting WHERE name='site_bg_mode') x);
INSERT INTO `ba_nft_setting` (`group`,`name`,`title`,`value`,`createtime`,`updatetime`)
SELECT * FROM (SELECT 'brand' AS grp,'site_accent' AS name,'C端辅色(#RRGGBB,空=主色派生)' AS title,'' AS value,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_nft_setting WHERE name='site_accent') x);
INSERT INTO `ba_nft_setting` (`group`,`name`,`title`,`value`,`createtime`,`updatetime`)
SELECT * FROM (SELECT 'brand' AS grp,'kk_icon_shape' AS name,'金刚区图标样式(circle=圆形/squircle=方圆/plain=直角)' AS title,'' AS value,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_nft_setting WHERE name='kk_icon_shape') x);
UPDATE `ba_nft_setting` SET `value`='squircle' WHERE `name`='kk_icon_shape' AND (`value`='' OR `value` IS NULL);

-- 4) 公告分类
CREATE TABLE IF NOT EXISTS `ba_nft_notice_category` (
  `id` int unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `title` varchar(50) NOT NULL DEFAULT '' COMMENT '分类名称',
  `weigh` int NOT NULL DEFAULT 50 COMMENT '权重(越大越前)',
  `status` tinyint unsigned NOT NULL DEFAULT 1 COMMENT '状态:0=隐藏,1=显示',
  `createtime` bigint NULL DEFAULT NULL COMMENT '创建时间',
  `updatetime` bigint NULL DEFAULT NULL COMMENT '更新时间',
  `deletetime` bigint unsigned NOT NULL DEFAULT 0 COMMENT '删除时间',
  PRIMARY KEY (`id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='公告分类表';

INSERT INTO `ba_nft_notice_category` (`id`,`title`,`weigh`,`status`,`createtime`,`updatetime`)
SELECT * FROM (SELECT 1 AS id,'公告' AS title,60 AS weigh,1 AS status,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_nft_notice_category WHERE id=1) x);
INSERT INTO `ba_nft_notice_category` (`id`,`title`,`weigh`,`status`,`createtime`,`updatetime`)
SELECT * FROM (SELECT 2 AS id,'活动' AS title,50 AS weigh,1 AS status,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_nft_notice_category WHERE id=2) x);
INSERT INTO `ba_nft_notice_category` (`id`,`title`,`weigh`,`status`,`createtime`,`updatetime`)
SELECT * FROM (SELECT 3 AS id,'系统' AS title,40 AS weigh,1 AS status,UNIX_TIMESTAMP() AS createtime,UNIX_TIMESTAMP() AS updatetime) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_nft_notice_category WHERE id=3) x);

-- 公告表加分类字段（存量数据按 type 映射到种子分类）
ALTER TABLE `ba_nft_announcement` ADD COLUMN IF NOT EXISTS `category_id` int unsigned NOT NULL DEFAULT 0 COMMENT '分类ID(0=未分类)' AFTER `type`;
UPDATE `ba_nft_announcement` SET `category_id` = CASE `type` WHEN 'notice' THEN 1 WHEN 'activity' THEN 2 ELSE 3 END WHERE `category_id` = 0;

-- 5) 菜单与按钮权限（挂在「数字藏品」目录 pid=91）
INSERT INTO `ba_admin_rule` (`pid`,`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`remark`,`weigh`,`status`,`update_time`,`create_time`)
SELECT * FROM (SELECT 91 AS pid,'menu' AS type,'验证码设置' AS title,'nft/captcha' AS name,'nft/captcha' AS path,'ShieldCheck' AS icon,'tab' AS menu_type,'' AS url,'/src/views/backend/nft/captcha/index.vue' AS component,1 AS keepalive,'none' AS extend,'分场景验证码独立开关配置' AS remark,88 AS weigh,1 AS status,UNIX_TIMESTAMP() AS update_time,UNIX_TIMESTAMP() AS create_time) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_admin_rule WHERE name='nft/captcha') x);
SET @captchaMenu = (SELECT id FROM (SELECT id FROM ba_admin_rule WHERE name='nft/captcha') x);
INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
VALUES ('button','查看','nft/captcha/index','','','link','','','0','none',@captchaMenu,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','保存配置','nft/captcha/cfg','','','link','','','0','none',@captchaMenu,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

INSERT INTO `ba_admin_rule` (`pid`,`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`remark`,`weigh`,`status`,`update_time`,`create_time`)
SELECT * FROM (SELECT 91 AS pid,'menu' AS type,'金刚区管理' AS title,'nft/kingkong' AS name,'nft/kingkong' AS path,'LayoutGrid' AS icon,'tab' AS menu_type,'' AS url,'/src/views/backend/nft/kingkong/index.vue' AS component,1 AS keepalive,'none' AS extend,'C端首页金刚区入口装修' AS remark,87 AS weigh,1 AS status,UNIX_TIMESTAMP() AS update_time,UNIX_TIMESTAMP() AS create_time) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_admin_rule WHERE name='nft/kingkong') x);
SET @kkMenu = (SELECT id FROM (SELECT id FROM ba_admin_rule WHERE name='nft/kingkong') x);
INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
VALUES ('button','查看','nft/kingkong/index','','','link','','','0','none',@kkMenu,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','添加/编辑','nft/kingkong/save','','','link','','','0','none',@kkMenu,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','删除','nft/kingkong/del','','','link','','','0','none',@kkMenu,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','显隐切换','nft/kingkong/status','','','link','','','0','none',@kkMenu,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','排序','nft/kingkong/sort','','','link','','','0','none',@kkMenu,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','图标样式','nft/kingkong/shape','','','link','','','0','none',@kkMenu,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

INSERT INTO `ba_admin_rule` (`pid`,`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`remark`,`weigh`,`status`,`update_time`,`create_time`)
SELECT * FROM (SELECT 91 AS pid,'menu' AS type,'公告分类' AS title,'nft/noticeCategory' AS name,'nft/noticeCategory' AS path,'Tags' AS icon,'tab' AS menu_type,'' AS url,'/src/views/backend/nft/noticeCategory/index.vue' AS component,1 AS keepalive,'none' AS extend,'公告分类管理（在用分类删除保护）' AS remark,86 AS weigh,1 AS status,UNIX_TIMESTAMP() AS update_time,UNIX_TIMESTAMP() AS create_time) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_admin_rule WHERE name='nft/noticeCategory') x);
SET @ncMenu = (SELECT id FROM (SELECT id FROM ba_admin_rule WHERE name='nft/noticeCategory') x);
INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
VALUES ('button','查看','nft/noticeCategory/index','','','link','','','0','none',@ncMenu,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','添加/编辑','nft/noticeCategory/save','','','link','','','0','none',@ncMenu,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','删除','nft/noticeCategory/del','','','link','','','0','none',@ncMenu,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP()),
       ('button','显隐切换','nft/noticeCategory/status','','','link','','','0','none',@ncMenu,1,UNIX_TIMESTAMP(),UNIX_TIMESTAMP());

-- 寄售手续费按钮权限
INSERT INTO `ba_admin_rule` (`type`,`title`,`name`,`path`,`icon`,`menu_type`,`url`,`component`,`keepalive`,`extend`,`pid`,`status`,`update_time`,`create_time`)
SELECT * FROM (SELECT 'button' AS type,'保存手续费率' AS title,'nft/consignment/feeSave' AS name,'' AS path,'' AS icon,'link' AS menu_type,'' AS url,'' AS component,'0' AS keepalive,'none' AS extend,170 AS pid,1 AS status,UNIX_TIMESTAMP() AS update_time,UNIX_TIMESTAMP() AS create_time) AS t
WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM ba_admin_rule WHERE name='nft/consignment/feeSave') x);
