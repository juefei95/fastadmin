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
        $search = trim((string)$this->request->get('search', '', 'strip_tags'));
        $players = Db::name('meow_player')->getTable();
        $progress = Db::name('meow_progress')->getTable();
        $users = Db::name('user')->getTable();
        $base = " FROM `{$players}` p INNER JOIN `{$users}` u ON u.id=p.user_id";
        $where = $search === '' ? '' : " WHERE (CAST(u.id AS CHAR) LIKE ? OR u.nickname LIKE ? OR u.username LIKE ? OR CONCAT('玩家',u.id) LIKE ?)";
        $bind = $search === '' ? [] : array_fill(0, 4, '%' . $search . '%');
        $total = (int)Db::query('SELECT COUNT(*) AS total' . $base . $where, $bind)[0]['total'];
        $sortFields = ['id'=>'u.id', 'completed'=>'completed', 'highest'=>'highest', 'last_time'=>'last_time'];
        $sort = $this->request->get('sort', 'id');
        $sort = isset($sortFields[$sort]) ? $sortFields[$sort] : 'u.id';
        $order = strtolower($this->request->get('order', 'asc')) === 'asc' ? 'ASC' : 'DESC';
        $rows = Db::query("SELECT u.id, u.nickname, u.username, u.avatar, COALESCE(g.completed,0) AS completed, COALESCE(g.highest,0) AS highest, g.last_time" . $base . " LEFT JOIN (SELECT user_id, COUNT(*) AS completed, MAX(level_id) AS highest, MAX(createtime) AS last_time FROM `{$progress}` GROUP BY user_id) g ON g.user_id=p.user_id" . $where . " ORDER BY {$sort} {$order}, u.id DESC LIMIT {$offset},{$limit}", $bind);
        foreach ($rows as &$row) {
            $name = trim((string)$row['nickname']);
            $row['name'] = !$name || $name === $row['username'] ? '玩家' . $row['id'] : $name;
            $row['avatar'] = $row['avatar'] ? cdnurl($row['avatar'], true) : '';
            unset($row['nickname'], $row['username']);
        }
        return json(['total'=>$total, 'rows'=>$rows]);
    }
}
