define(['jquery', 'bootstrap', 'backend', 'form'], function ($, undefined, Backend, Form) {
    return {index: function () { Backend.api.bindevent(); }, config: function () { Form.api.bindevent($('#game-config-form')); }};
});
