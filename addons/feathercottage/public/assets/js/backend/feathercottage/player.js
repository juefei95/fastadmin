define(['jquery', 'bootstrap', 'backend', 'table'], function ($, undefined, Backend, Table) {
    return {
        index: function () {
            Table.api.init({extend: {index_url: 'feathercottage/player/index'}});
            var table = $('#table');
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                commonSearch: false,
                showToggle: false,
                showExport: false,
                columns: [[
                    {field: 'id', title: '会员 ID'},
                    {field:'avatar',title:'头像',formatter:Table.api.formatter.image},
                    {field:'works',title:'作品数'},
                    {field:'likes',title:'累计获赞'},
                    {field:'comments',title:'评论数'},
                    {title:'查看',formatter:function(){
                        return '<button class="btn btn-xs btn-info works">作品</button> <button class="btn btn-xs btn-primary comments">评论</button>';
                    },events:{
                        'click .works':function(e,v,row){Fast.api.open('feathercottage/work/index?user_id='+row.id,'玩家作品');},
                        'click .comments':function(e,v,row){Fast.api.open('feathercottage/comment/index?user_id='+row.id,'玩家评论');}
                    }},
                    {field: 'nickname', title: '昵称', escape: true},
                    {field: 'status', title: '会员状态', formatter: function (value) {
                        return value === 'normal' ? '正常' : '已停用';
                    }},
                    {field: 'jointime', title: '会员注册时间', formatter: Table.api.formatter.datetime},
                    {field: 'createtime', title: '小游戏绑定时间', formatter: Table.api.formatter.datetime},
                    {field: 'logintime', title: '最近游戏登录', formatter: Table.api.formatter.datetime}
                ]]
            });
            Table.api.bindevent(table);
        }
    };
});
