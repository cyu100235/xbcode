<?php
/**
 * SQLite 数据库配置注入（框架级）
 *
 * 本文件经 plugin/xbCode/config/autoload.php 注册，在 support/bootstrap.php 中
 * 于全部 bootstrap 类执行之前载入；此时 .env 与项目配置已就绪，
 * 可在此把 think-orm 默认连接按 DB_TYPE 切换为 SQLite。
 */
\plugin\xbCode\bootstrap\DatabaseSqlite::apply();
