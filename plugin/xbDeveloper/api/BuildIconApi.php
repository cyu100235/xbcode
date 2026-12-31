<?php
/**
 * 积木云渲染器
 * @package  XbCode
 * @author   楚羽幽 <958416459@qq.com>
 * @license  Apache License 2.0
 * @link     http://www.xbcode.net
 * @document http://doc.xbcode.net
 */
namespace plugin\xbDeveloper\api;

use Exception;

/**
 * 安装包图标处理（PNG / JPG / WEBP 转 ICO）
 * @copyright 贵州积木云网络科技有限公司
 * @author 楚羽幽 958416459@qq.com
 */
class BuildIconApi
{
    /**
     * ICO 包含的图标尺寸
     * @var int[]
     */
    protected array $sizes = [16, 24, 32, 48, 64, 128, 256];

    /**
     * 创建实例
     * @return static
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public static function make()
    {
        return new static();
    }

    /**
     * 将图片文件标准化为 256x256 PNG 并生成多尺寸 ICO
     * @param string $srcPath 源图片路径
     * @param string $destPng 输出 PNG 路径
     * @param string $destIco 输出 ICO 路径
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function convert(string $srcPath, string $destPng, string $destIco): void
    {
        if (!is_file($srcPath)) {
            throw new Exception('图标源文件不存在');
        }
        $info = @getimagesize($srcPath);
        if (!$info || empty($info[0]) || empty($info[1])) {
            throw new Exception('上传的图标文件不是有效的图片');
        }
        $type = $info[2] ?? 0;
        $src = null;
        switch ($type) {
            case IMAGETYPE_PNG:
                $src = @imagecreatefrompng($srcPath);
                break;
            case IMAGETYPE_JPEG:
                $src = @imagecreatefromjpeg($srcPath);
                break;
            case IMAGETYPE_WEBP:
                $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : null;
                break;
            case IMAGETYPE_GIF:
                $src = @imagecreatefromgif($srcPath);
                break;
        }
        if (!$src) {
            throw new Exception('图标格式不受支持，请上传 PNG / JPG / WEBP 图片');
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $canvas = imagecreatetruecolor(256, 256);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, 255, 255, $transparent);
        $scale = min(256 / $w, 256 / $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dx = (int) floor((256 - $nw) / 2);
        $dy = (int) floor((256 - $nh) / 2);
        imagecopyresampled($canvas, $src, $dx, $dy, 0, 0, $nw, $nh, $w, $h);
        if (!@imagepng($canvas, $destPng, 9)) {
            throw new Exception('生成图标 PNG 失败');
        }
        $ico = $this->buildIco($canvas);
        if (file_put_contents($destIco, $ico) === false) {
            throw new Exception('生成图标 ICO 失败');
        }
        imagedestroy($src);
        imagedestroy($canvas);
    }

    /**
     * 将 PNG 文件转为 ICO（用于默认图标生成）
     * @param string $srcPng 源 PNG 文件
     * @param string $destIco 输出 ICO 路径
     * @throws Exception
     * @return void
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    public function convertPngToIco(string $srcPng, string $destIco): void
    {
        $img = @imagecreatefrompng($srcPng);
        if (!$img) {
            throw new Exception('读取 PNG 失败');
        }
        $ico = $this->buildIco($img);
        file_put_contents($destIco, $ico);
        imagedestroy($img);
    }

    /**
     * 根据 256x256 画布生成 ICO 二进制
     * @param \GdImage|resource $canvas
     * @return string
     * @copyright 贵州积木云网络科技有限公司
     * @author 楚羽幽 958416459@qq.com
     */
    protected function buildIco($canvas): string
    {
        $images = [];
        foreach ($this->sizes as $size) {
            $img = imagecreatetruecolor($size, $size);
            imagealphablending($img, false);
            imagesavealpha($img, true);
            $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
            imagefilledrectangle($img, 0, 0, $size - 1, $size - 1, $transparent);
            imagecopyresampled($img, $canvas, 0, 0, 0, 0, $size, $size, imagesx($canvas), imagesy($canvas));
            ob_start();
            imagepng($img, null, 9);
            $data = (string) ob_get_clean();
            imagedestroy($img);
            $images[$size] = $data;
        }
        $count = count($images);
        $header = pack('vvv', 0, 1, $count);
        $entries = '';
        $blobs = '';
        $offset = 6 + 16 * $count;
        foreach ($images as $size => $data) {
            $entries .= chr($size >= 256 ? 0 : $size);
            $entries .= chr($size >= 256 ? 0 : $size);
            $entries .= chr(0) . chr(0);
            $entries .= pack('vv', 1, 32);
            $entries .= pack('V', strlen($data));
            $entries .= pack('V', $offset);
            $offset += strlen($data);
            $blobs .= $data;
        }
        return $header . $entries . $blobs;
    }
}
