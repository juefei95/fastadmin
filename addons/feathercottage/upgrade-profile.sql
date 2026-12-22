-- 仅供已有且尚未增加 avatar 列的项目执行一次。按项目实际表前缀替换 fa_。
ALTER TABLE fa_feathercottage_work ADD COLUMN avatar varchar(255) NOT NULL DEFAULT '' AFTER nickname;
ALTER TABLE fa_feathercottage_comment ADD COLUMN avatar varchar(255) NOT NULL DEFAULT '' AFTER nickname;
