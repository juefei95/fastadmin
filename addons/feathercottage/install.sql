CREATE TABLE IF NOT EXISTS __PREFIX__feathercottage_work (
 id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id int unsigned NOT NULL,
 room varchar(16) NOT NULL,
 nickname varchar(32) NOT NULL,
 avatar varchar(255) NOT NULL DEFAULT '',
 title varchar(64) NOT NULL,
 layout mediumtext NOT NULL,
 likes int unsigned NOT NULL DEFAULT 0,
 comments int unsigned NOT NULL DEFAULT 0,
 status enum('normal','hidden') NOT NULL DEFAULT 'normal',
 createtime int unsigned NOT NULL,
 KEY popularity(status,likes,id), KEY recent(status,id), KEY author(user_id,createtime), KEY room_idx(room,status,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS __PREFIX__feathercottage_comment (
 id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
 work_id int unsigned NOT NULL,
 user_id int unsigned NOT NULL,
 nickname varchar(32) NOT NULL,
 avatar varchar(255) NOT NULL DEFAULT '',
 content varchar(160) NOT NULL,
 status enum('normal','hidden') NOT NULL DEFAULT 'normal',
 createtime int unsigned NOT NULL,
 KEY thread(work_id,status,id), KEY author(user_id,createtime),
 FOREIGN KEY (work_id) REFERENCES __PREFIX__feathercottage_work(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS __PREFIX__feathercottage_like (
 id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
 work_id int unsigned NOT NULL,
 user_id int unsigned NOT NULL,
 createtime int unsigned NOT NULL,
 UNIQUE KEY voter(work_id,user_id), KEY author(user_id),
 FOREIGN KEY (work_id) REFERENCES __PREFIX__feathercottage_work(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
