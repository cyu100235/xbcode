-- 表结构：`xb_dict`
CREATE TABLE IF NOT EXISTS `xb_dict` (
  `id` int unsigned NOT NULL AUTO_INCREMENT COMMENT '序号',
  `label` varchar(100) NOT NULL DEFAULT '' COMMENT '字典名称（取枚举类注释）',
  `class_namespace` varchar(191) NOT NULL DEFAULT '' COMMENT '枚举类命名空间（不含前导反斜杠）',
  `plugin_name` varchar(50) NOT NULL DEFAULT '' COMMENT '所属插件标识（枚举类所在目录名）',
  `dict_data` text COMMENT '字典数据（JSON对象，键为枚举value，值为枚举label）',
  `create_at` datetime DEFAULT NULL COMMENT '创建时间',
  `update_at` datetime DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `uniq_class` (`class_namespace`) USING BTREE,
  KEY `idx_plugin` (`plugin_name`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='数据字典（枚举类）';
