<?php
namespace addons\feathercottage\library;

use think\Db;

class Gallery
{
    const ROOMS = ['ramen'=>'深夜拉面屋','tea'=>'得闲饮茶','retro'=>'穿越80年代','bathroom'=>'泡泡浴室'];

    public static function table($name)
    {
        return Db::name('feathercottage_'.$name);
    }

    public static function work($id, $lock = false)
    {
        $row = self::table('work')->where(['id'=>$id,'status'=>'normal'])->lock($lock)->find();
        if (!$row) {
            throw new \DomainException('作品不存在或已下架。');
        }
        return $row;
    }

    public static function present($row, $uid, $liked = false)
    {
        return [
            'id'=>$row['id'],'nickname'=>$row['nickname'],'avatar'=>$row['avatar'] ?? '','room'=>$row['room'],'title'=>$row['title'],
            'layout'=>json_decode($row['layout'],true),'likes'=>(int)$row['likes'],'comments'=>(int)$row['comments'],
            'own'=>$uid == $row['user_id'],'liked'=>$liked,'createdAt'=>$row['createtime']*1000
        ];
    }

    public static function comments($work, $uid, $offset)
    {
        $rows = self::table('comment')->where(['work_id'=>$work['id'],'status'=>'normal'])
            ->order('id desc')->limit($offset,21)->select();
        $comments = [];
        foreach (array_slice($rows,0,20) as $row) {
            $comments[] = ['id'=>$row['id'],'nickname'=>$row['nickname'],'avatar'=>$row['avatar'] ?? '','text'=>$row['content'],
                'removable'=>$uid == $row['user_id'] || $uid == $work['user_id']];
        }
        return ['comments'=>$comments,'moreComments'=>count($rows)>20];
    }

    // All writers lock the parent work before changing its interactions.
    public static function recount($id, $kind)
    {
        $query = self::table($kind)->where('work_id',$id);
        if ($kind === 'comment') {
            $query->where('status','normal');
        }
        self::table('work')->where('id',$id)->update([$kind.'s'=>$query->count()]);
    }

    public static function rate($uid, $kind, $max)
    {
        Db::name('user')->where('id',$uid)->lock(true)->find();
        if (self::table($kind)->where('user_id',$uid)->where('createtime','>',time()-60)->count() >= $max) {
            throw new \DomainException('操作太快啦，请稍后再试。');
        }
    }

    public static function layout($room, $data)
    {
        $invalid = new \DomainException('请检查关卡和贴纸布局。');
        $catalog = json_decode(file_get_contents(__DIR__.'/pieces.json'),true);
        if (!is_string($room) || !isset($catalog[$room]) || !is_array($data) || !$data ||
            count($data)>count($catalog[$room]) || strlen(json_encode($data,JSON_UNESCAPED_UNICODE))>65536) {
            throw $invalid;
        }
        $out = $seen = [];
        foreach ($data as $id=>$pose) {
            if ($room === 'bathroom') {
                if (!is_array($pose) || !isset($pose[0],$pose[1])) {
                    throw $invalid;
                }
                [$id,$pose] = $pose;
            }
            if (!is_string($id) || !isset($catalog[$room][$id]) || isset($seen[$id]) || !is_array($pose)) {
                throw $invalid;
            }
            $seen[$id] = true;
            $surface = $room==='bathroom' ? ($pose['slot'] ?? '') : ($pose['surface'] ?? '');
            if (!is_string($surface) || !in_array($surface,$catalog[$room][$id],true)) {
                throw $invalid;
            }
            $coords = $room==='bathroom' ? ($pose['box'] ?? []) : [$pose['x'] ?? null,$pose['y'] ?? null];
            if (!is_array($coords) || !isset($coords[0],$coords[1])) {
                throw $invalid;
            }
            foreach ([$coords[0],$coords[1]] as $n) {
                if ((!is_int($n) && !is_float($n)) || abs($n)>4096) {
                    throw $invalid;
                }
            }
            if ($room==='bathroom') {
                $out[] = [$id,['slot'=>$surface,'box'=>[$coords[0],$coords[1]]]];
            } else {
                $out[$id] = ['surface'=>$surface,'x'=>$coords[0],'y'=>$coords[1],'flipped'=>($pose['flipped'] ?? false)===true];
            }
        }
        if ($room!=='bathroom') {
            foreach ($out as $key=>$value) {
                $parents = [$key=>true];
                while (strpos($value['surface'],'/')!==false) {
                    $parent = explode('/',$value['surface'],2)[0];
                    if (!isset($out[$parent]) || isset($parents[$parent])) {
                        throw $invalid;
                    }
                    $parents[$parent] = true;
                    $value = $out[$parent];
                }
            }
        }
        return json_encode($out);
    }
}
