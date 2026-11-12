define(['jquery', 'bootstrap', 'backend', 'table'], function ($, undefined, Backend, Table) {
    return {index: function () {
        Table.api.init({extend: {index_url: 'meow_player/index' + location.search, table: 'user'}});
        var table = $('#table');
        table.bootstrapTable({url: $.fn.bootstrapTable.defaults.extend.index_url, pk: 'id', sortName: 'id', columns: [[
            {field: 'id', title: 'ID', sortable: true},
            {field: 'username', title: '用户名', operate: 'LIKE'},
            {field: 'nickname', title: '昵称', operate: 'LIKE'},
            {field: 'jointime', title: '注册时间', operate: 'RANGE', addclass: 'datetimerange', formatter: Table.api.formatter.datetime},
            {field: 'logintime', title: '最近登录', operate: 'RANGE', addclass: 'datetimerange', formatter: Table.api.formatter.datetime},
            {field: 'status', title: '状态', searchList: {normal: '正常', hidden: '禁用'}, formatter: Table.api.formatter.status}
        ]]});
        Table.api.bindevent(table);
    }};
});
