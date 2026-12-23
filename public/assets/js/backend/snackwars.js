define(['jquery', 'bootstrap', 'backend'], function ($, undefined, Backend) {
    return {index: function () { Backend.api.bindevent(); }};
});
