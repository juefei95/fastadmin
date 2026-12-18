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
