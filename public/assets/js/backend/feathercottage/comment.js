define(['backend/feathercottage/gallery'], function (gallery) {
    return {index: function () { gallery('comment'); }};
});
