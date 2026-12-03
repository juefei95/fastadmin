<?php
namespace app\admin\controller\checkin;

use app\common\controller\Backend;
use addons\checkin\library\TutorialPdf;

class Tutorial extends Backend
{
    public function index()
    {
        $path = ROOT_PATH . 'public' . TutorialPdf::URL;
        $this->view->assign('tutorial', [
            'exists' => is_file($path),
            'size' => is_file($path) ? round(filesize($path) / 1024, 1) : 0,
            'updated' => is_file($path) ? gmdate('Y-m-d H:i:s', filemtime($path) + 28800) : '',
            'url' => TutorialPdf::URL . '?v=' . (is_file($path) ? filemtime($path) : 0),
        ]);
        return $this->view->fetch();
    }

    public function upload()
    {
        if (!$this->request->isPost()) $this->error('请求方法错误');
        $this->token();
        $file = $this->request->file('file');
        if (!$file || !$file->isValid() || (int)$file->getInfo('error') !== UPLOAD_ERR_OK) {
            $this->error('请选择 PDF 文件，文件大小不能超过服务器上传限制');
        }
        try {
            $publisher = new TutorialPdf(ROOT_PATH . 'public/uploads/checkin');
            $publisher->publish($file->getPathname(), $file->getInfo('name'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());
        }
        $this->success('教程上传成功');
    }
}
