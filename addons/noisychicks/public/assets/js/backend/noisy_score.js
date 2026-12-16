define(['jquery','bootstrap','backend','table'], function ($, undefined, Backend, Table) {
    return {index: function () {
        Table.api.init({extend: {index_url: 'noisy_score/index', table: 'noisy_score'}});
        var table = $('#table');
        table.bootstrapTable({url: $.fn.bootstrapTable.defaults.extend.index_url, pk: 'id', sortName: 'id', sortOrder: 'desc', columns: [[
            {field: 'id', title: '记录 ID', sortable: true}, {field: 'user_id', title: '玩家 ID'},
            {field: 'nickname', title: '昵称', operate: false, formatter: function (value) { return $('<span>').text(value || '').html(); }}, {field: 'score', title: '本局分数'},
            {field: 'duration', title: '时长（秒）'}, {field: 'createtime', title: '结算时间', operate: false, formatter: Table.api.formatter.datetime}
        ]]});
        Table.api.bindevent(table);
    }};
});
