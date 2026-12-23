<?php
namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;

/** 零食战争玩家存档（只读）。 */
class Snackwars extends Backend
{
    public function index()
    {
        $page = Db::name('snackwars_save')->field('id,progress,version')->order('id', 'desc')->paginate(20);
        $rows = [];
        foreach ($page as $row) {
            $data = json_decode($row['progress'], true);
            $valid = is_array($data);
            $stars = $valid && isset($data['stars']) && is_array($data['stars']) ? $data['stars'] : [];
            $rows[] = [
                'id'=>(int)$row['id'], 'version'=>(int)$row['version'],
                'coins'=>$valid ? max(0, (int)($data['coins'] ?? 0)) : 0,
                'level'=>$valid ? min(3, max(1, (int)($data['lastLevel'] ?? 0)+1)) : 1,
                'stars'=>array_sum(array_map('intval', $stars)),
                'state'=>$row['progress'] === '' ? '尚无存档' : ($valid ? '正常' : '存档异常'),
            ];
        }
        $this->view->assign('rows', $rows);
        $this->view->assign('total', $page->total());
        $this->view->assign('pagination', $page->render());
        return $this->view->fetch();
    }
}
