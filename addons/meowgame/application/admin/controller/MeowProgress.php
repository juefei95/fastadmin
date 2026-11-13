<?php
namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;

class MeowProgress extends Backend
{
    public function index()
    {
        if (!$this->request->isAjax()) return $this->view->fetch();

        $offset = max(0, (int)$this->request->get('offset', 0));
        $limit = max(1, min(100, (int)$this->request->get('limit', 20)));
        $players = Db::name('meow_player')->getTable();
        $progress = Db::name('meow_progress')->getTable();
        $users = Db::name('user')->getTable();
        $base = " FROM `{$players}` p INNER JOIN `{$users}` u ON u.id=p.user_id";
        $total = (int)Db::query('SELECT COUNT(*) AS total' . $base)[0]['total'];
        $stats = Db::query("SELECT COUNT(CASE WHEN r.createtime >= ? AND r.createtime < ? THEN 1 END) AS today_count, COALESCE(MAX(r.level_id),0) AS max_level FROM `{$progress}` r INNER JOIN `{$players}` p ON p.user_id=r.user_id INNER JOIN `{$users}` u ON u.id=p.user_id", [strtotime('today'), strtotime('tomorrow')])[0];
        $rows = Db::query("SELECT u.id, u.nickname, u.username, COALESCE(g.completed,0) AS completed, COALESCE(g.highest,0) AS highest, g.last_time" . $base . " LEFT JOIN (SELECT user_id, COUNT(*) AS completed, MAX(level_id) AS highest, MAX(createtime) AS last_time FROM `{$progress}` GROUP BY user_id) g ON g.user_id=p.user_id ORDER BY completed DESC, u.id ASC LIMIT {$offset},{$limit}");
        foreach ($rows as &$row) {
            $name = trim((string)$row['nickname']);
            $row['name'] = !$name || $name === $row['username'] ? '玩家' . $row['id'] : $name;
            unset($row['nickname'], $row['username']);
        }
        return json(['total'=>$total, 'rows'=>$rows, 'stats'=>['players'=>$total, 'today'=>(int)$stats['today_count'], 'highest'=>(int)$stats['max_level']]]);
    }
}
