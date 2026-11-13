define(['jquery', 'bootstrap', 'backend', 'table'], function ($, undefined, Backend, Table) {
    return {index: function () {
        Table.api.init({extend: {index_url: 'meow_progress/index' + location.search, table: 'meow_progress'}});
        var table = $('#table');
        table.bootstrapTable({
            url: $.fn.bootstrapTable.defaults.extend.index_url,
            pk: 'id', search: false, commonSearch: false,
            responseHandler: function (response) {
                var stats = response.stats || {};
                $('#stat-players').text(stats.players == null ? '—' : stats.players);
                $('#stat-today').text(stats.today == null ? '—' : stats.today);
                $('#stat-highest').text(stats.highest == null ? '—' : stats.highest);
                return response;
            },
            columns: [[
                {field: 'name', title: '玩家', formatter: function (value) { return $('<div>').text(value || '').html(); }},
                {field: 'completed', title: '通关数'},
                {field: 'highest', title: '最高关卡', formatter: function (value) { return Number(value) || '—'; }},
                {field: 'last_time', title: '最后通关', formatter: function (value, row, index) { return value ? Table.api.formatter.datetime.call(this, value, row, index) : '—'; }}
            ]]
        });
        $('#refresh-progress').on('click', function () { table.bootstrapTable('refresh'); });
        Table.api.bindevent(table);
    }};
});
