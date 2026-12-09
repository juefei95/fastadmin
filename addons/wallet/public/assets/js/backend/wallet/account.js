define(['jquery', 'bootstrap', 'backend'], function ($, undefined, Backend) {
    var Controller = {
        index: function () {
            $('.js-adjust-coin').prop('disabled', false);
            $(document).on('click.walletAdjust', '.js-adjust-coin', function () {
                var button = $(this);
                $('#coin-adjust')[0].reset();
                $('#coin-adjust-user-id').val(button.data('user-id'));
                $('#coin-adjust-user').text('用户：' + button.data('username') + '（ID ' + button.data('user-id') + '）');
                $('#coin-adjust-modal').modal('show');
            });
            $('#coin-adjust').on('submit.walletAdjust', function (e) {
                e.preventDefault();
                var form = this;
                var submit = $(form).find('[type=submit]').prop('disabled', true);
                $.post(form.action, $(form).serialize(), function (result) {
                    if (result.code === 1) {
                        $('#coin-adjust-modal').modal('hide');
                        Toastr.success(result.msg);
                        location.reload();
                    } else {
                        Toastr.error(result.msg || '调整失败');
                    }
                }, 'json').fail(function () {
                    Toastr.error('请求失败');
                }).always(function () {
                    submit.prop('disabled', false);
                });
            });
        },
        ledger: function () {
            var modal = $('#wallet-statistics-modal');
            var content = $('#wallet-statistics-content');
            var loading = $('#wallet-statistics-loading');
            var error = $('#wallet-statistics-error');
            var picker = $('#wallet-statistics-type');
            var metricButtons = $('[data-wallet-metric]');
            var table = modal.find('table');
            var snapshot = null;
            var metric = 'counts';
            var period = 'week';
            var pending = false;
            var request = null;

            function number(value) {
                return (metric === 'amounts' && value > 0 ? '+' : '') + value.toLocaleString('zh-CN');
            }
            function cells(tr, values) {
                values.forEach(function (value) {
                    var cell = $('<td>').text(number(value));
                    if (metric === 'amounts') cell.addClass(value > 0 ? 'wallet-in' : value < 0 ? 'wallet-out' : '');
                    tr.append(cell);
                });
            }
            function render() {
                if (!snapshot) return;
                var selected = picker.val();
                var rows = snapshot.rows.filter(function (row) { return !selected || row.type === selected; });
                var todayOnly = snapshot.dates.length === 1;
                var totals = snapshot.dates.map(function () { return 0; });
                var body = table.find('tbody').empty();
                rows.forEach(function (row) {
                    var values = row[metric];
                    var tr = $('<tr>');
                    var label = $('<th scope="row">').text(row.label);
                    label.append($('<small>').text(row.type));
                    tr.append(label);
                    var total = 0;
                    values.forEach(function (value, index) { totals[index] += value; total += value; });
                    cells(tr, todayOnly ? values : values.concat([total]));
                    body.append(tr);
                });
                if (!rows.length) body.append($('<tr>').append($('<td class="text-center">').attr('colspan', snapshot.dates.length + (todayOnly ? 1 : 2)).text(todayOnly ? '今日暂无流水' : '最近 7 天暂无流水')));
                var total = totals.reduce(function (sum, value) { return sum + value; }, 0);
                var footer = $('<tr>').append($('<th scope="row">').text(metric === 'counts' ? '总计' : '净变动合计'));
                cells(footer, todayOnly ? totals : totals.concat([total]));
                table.find('tfoot').empty().append(footer);
                metricButtons.each(function () {
                    var active = $(this).data('wallet-metric') === metric;
                    $(this).toggleClass('btn-primary', active).toggleClass('btn-default', !active).attr('aria-pressed', String(active));
                });
                $('#wallet-statistics-definition').text(metric === 'counts' ? '每条流水计 1 笔；无记录日期显示 0' : '按实际变动汇总：正数增加，负数扣减（单位：个）');
                $('#wallet-statistics-total').text('合计 ' + number(total) + (metric === 'counts' ? ' 笔' : ' 个'));
            }

            $('.js-wallet-statistics').on('click.walletStatistics', function () {
                if (pending) return;
                period = $(this).data('wallet-period') || period;
                pending = true;
                snapshot = null;
                metric = 'counts';
                $('.js-wallet-statistics').prop('disabled', true);
                content.prop('hidden', true);
                error.prop('hidden', true);
                loading.prop('hidden', false);
                modal.toggleClass('wallet-stats-today', period === 'today');
                $('#wallet-statistics-title').text(period === 'today' ? '今日 · 类型统计' : '最近 7 天 · 类型统计');
                modal.modal('show');
                var form = $('.wallet-filter');
                request = $.ajax({
                    url: form.attr('action'), type: 'GET', dataType: 'json', cache: false,
                    data: form.serialize() + '&statistics=1&period=' + period
                }).done(function (result) {
                    if (!result || result.code !== 1 || !result.data || !Array.isArray(result.data.dates) || !Array.isArray(result.data.rows)) {
                        error.find('span').text((result && result.msg) || '统计失败，请重试');
                        error.prop('hidden', false);
                        return;
                    }
                    snapshot = result.data;
                    picker.empty();
                    if (!snapshot.filters.type) picker.append($('<option>').val('').text('全部类型'));
                    snapshot.rows.forEach(function (row) { picker.append($('<option>').val(row.type).text(row.label + '（' + row.type + '）')); });
                    picker.val(snapshot.filters.type || '');
                    var last = snapshot.dates.length - 1;
                    var head = $('<tr>').append($('<th scope="col">').text('类型'));
                    snapshot.dates.forEach(function (date, index) { head.append($('<th scope="col">').text(date.slice(5) + (index === last ? ' 今日' : ''))); });
                    if (snapshot.dates.length > 1) head.append($('<th scope="col">').text('7 天合计'));
                    table.find('thead').empty().append(head);
                    table.attr('aria-label', snapshot.dates.length === 1 ? '今日类型统计' : '最近七天每日类型统计');
                    $('#wallet-statistics-range').text(snapshot.dates[0] + (last ? ' 至 ' + snapshot.dates[last] : '') + ' · 北京时间');
                    $('#wallet-statistics-scope').text((snapshot.filters.user_id ? '用户 ID：' + snapshot.filters.user_id : '全部用户') + ' · 币种：' + snapshot.filters.currency);
                    $('#wallet-statistics-time').text('查询时间：' + snapshot.queried_at + '（北京时间）；今日截至本次查询时刻');
                    render();
                    content.prop('hidden', false);
                }).fail(function (xhr, status) {
                    if (status === 'abort') return;
                    error.find('span').text('统计请求失败，请重试');
                    error.prop('hidden', false);
                }).always(function () {
                    loading.prop('hidden', true);
                    pending = false;
                    request = null;
                    $('.js-wallet-statistics').prop('disabled', false);
                });
            });
            picker.on('change.walletStatistics', render);
            metricButtons.on('click.walletStatistics', function () { metric = $(this).data('wallet-metric'); render(); });
            modal.on('hidden.bs.modal', function () {
                if (request) request.abort();
                snapshot = null;
                content.prop('hidden', true);
            });
        }
    };
    return Controller;
});
