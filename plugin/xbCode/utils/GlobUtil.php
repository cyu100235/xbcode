<?php
/**
 * 积木云渲染器
 * @package   XbCode
 * @author    楚羽幽 <958416459@qq.com>
 * @license   Apache License 2.0
 * @link      http://www.xbcode.net
 * @document  http://doc.xbcode.net
 */
namespace plugin\xbCode\utils;

/**
 * 兼容 phar 与普通文件系统的通配符扫描工具
 *
 * PHP 原生 glob() 不支持 phar:// 流，单文件部署时需要逐级扫描目录。
 * 该类不依赖 xb_glob() 公共函数，可在配置加载阶段直接调用。
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class GlobUtil
{
    /**
     * 通配符扫描
     * @param string $pattern 匹配表达式
     * @param int $flags 原生 glob 标记（支持 GLOB_ONLYDIR）
     * @return array
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function match(string $pattern, int $flags = 0): array
    {
        $normalized = str_replace('\\', '/', $pattern);
        if (!str_starts_with($normalized, 'phar://')) {
            return glob($pattern, $flags) ?: [];
        }
        $root = rtrim(str_replace('\\', '/', base_path()), '/');
        if (!str_starts_with($normalized, $root . '/')) {
            return [];
        }
        $segments = explode('/', substr($normalized, strlen($root) + 1));
        $paths = [$root];
        foreach ($segments as $segment) {
            $next = [];
            foreach ($paths as $dir) {
                if ($segment === '' || $segment === '.') {
                    $next[] = $dir;
                    continue;
                }
                if ($segment === '..') {
                    $next[] = dirname($dir);
                    continue;
                }
                if (strpbrk($segment, '*?[') === false) {
                    $candidate = $dir . '/' . $segment;
                    if (file_exists($candidate)) {
                        $next[] = $candidate;
                    }
                    continue;
                }
                $entries = @scandir($dir);
                if ($entries === false) {
                    continue;
                }
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..' || !fnmatch($segment, $entry)) {
                        continue;
                    }
                    $next[] = $dir . '/' . $entry;
                }
            }
            $paths = $next;
            if (empty($paths)) {
                break;
            }
        }
        $onlyDirFlag = defined('GLOB_ONLYDIR') ? GLOB_ONLYDIR : 0;
        if ($onlyDirFlag && ($flags & $onlyDirFlag)) {
            $paths = array_values(array_filter($paths, 'is_dir'));
        }
        sort($paths);
        return $paths;
    }
}
