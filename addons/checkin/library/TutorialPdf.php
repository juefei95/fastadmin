<?php
namespace addons\checkin\library;

class TutorialPdf
{
    const URL = '/uploads/checkin/usage_tutorial.pdf';
    const MAX_SIZE = 10 * 1024 * 1024;
    private $directory;

    public function __construct($directory)
    {
        $this->directory = rtrim($directory, '/\\');
    }

    public function publish($source, $originalName)
    {
        if (strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== 'pdf') {
            throw new \RuntimeException('仅支持 PDF 文件');
        }
        clearstatcache(true, $source);
        $size = is_file($source) ? filesize($source) : 0;
        if ($size < 1 || $size > self::MAX_SIZE) throw new \RuntimeException('PDF 文件大小须在 1 字节至 10MB 之间');
        $handle = fopen($source, 'rb');
        if (!$handle) throw new \RuntimeException('无法读取上传文件');
        try {
            $header = fread($handle, 8);
            fseek($handle, max(0, $size - 2048));
            $tail = stream_get_contents($handle);
        } finally {
            fclose($handle);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($source);
        if (substr($header, 0, 5) !== '%PDF-' || strpos($tail, '%%EOF') === false || $mime !== 'application/pdf') {
            throw new \RuntimeException('文件不是有效的 PDF，请重新导出后上传');
        }
        if (!is_dir($this->directory) && !mkdir($this->directory, 0755, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('无法创建教程目录，请检查目录写入权限');
        }
        $pending = tempnam($this->directory, '.tutorial-');
        if ($pending === false) throw new \RuntimeException('无法保存教程，请检查目录写入权限');
        try {
            if (!copy($source, $pending) || filesize($pending) !== $size || !chmod($pending, 0644)) {
                throw new \RuntimeException('教程保存失败，原教程保持不变');
            }
            // Publish only a complete file; readers continue using the old PDF until replacement.
            if (!rename($pending, $this->directory . '/usage_tutorial.pdf')) {
                throw new \RuntimeException('教程替换失败，请检查目录写入权限');
            }
        } finally {
            if (is_file($pending)) unlink($pending);
        }
    }
}
