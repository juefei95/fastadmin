define(['jquery', 'bootstrap', 'backend', 'table'], function ($, undefined, Backend, Table) {
    return {index: function () {
        Table.api.init({extend: {index_url: 'meow_progress/index' + location.search, table: 'meow_progress'}});
        var table = $('#table');
        table.bootstrapTable({
            url: $.fn.bootstrapTable.defaults.extend.index_url,
            pk: 'id', sortName: 'id', sortOrder: 'asc', search: true, commonSearch: false,
            columns: [[
                {field: 'id', title: '玩家ID', sortable: true},
                {field: 'avatar', title: '头像', formatter: function (value) {
                    if (!value || !/^(https?:\/\/|\/)/i.test(value)) return '<span class="fa fa-user-circle" style="font-size:30px;color:#d0a88f"></span>';
                    return $('<img>').attr({src: value, alt: '头像', width: 36, height: 36}).css({'border-radius':'50%', 'object-fit':'cover'}).prop('outerHTML');
                }},
                {field: 'name', title: '玩家', formatter: function (value) { return $('<div>').text(value || '').html(); }},
                {field: 'completed', title: '通关数', sortable: true},
                {field: 'highest', title: '最高关卡', sortable: true, formatter: function (value) { return Number(value) || '—'; }},
                {field: 'last_time', title: '最后通关', sortable: true, formatter: function (value, row, index) { return value ? Table.api.formatter.datetime.call(this, value, row, index) : '—'; }}
            ]]
        });
        Table.api.bindevent(table);
    }};
});
