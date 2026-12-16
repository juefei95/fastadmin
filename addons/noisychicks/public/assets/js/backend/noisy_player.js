define(['jquery','bootstrap','backend','table'], function ($, undefined, Backend, Table) {
    return {index: function () {
        Table.api.init({extend: {index_url: 'noisy_player/index', table: 'user'}});
        var table = $('#table');
        table.bootstrapTable({url: $.fn.bootstrapTable.defaults.extend.index_url, pk: 'id', sortName: 'id', columns: [[
            {field: 'id', title: 'ID'}, {field: 'avatar', title: '头像', operate: false, events: Table.api.events.image, formatter: Table.api.formatter.image},
            {field: 'nickname', title: '昵称', formatter: function (value) { return $('<span>').text(value || '').html(); }}, {field: 'jointime', title: '注册时间', formatter: Table.api.formatter.datetime},
            {field: 'logintime', title: '最近登录', formatter: Table.api.formatter.datetime},
            {field: 'status', title: '状态', formatter: Table.api.formatter.status}
        ]]});
        Table.api.bindevent(table);
    }};
});
