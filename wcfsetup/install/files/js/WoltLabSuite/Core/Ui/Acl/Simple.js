/**
 * @deprecated 6.3 Use `WoltLabSuite/Core/Component/Acl/Simple` instead.
 * @woltlabExcludeBundle all
 */
define(["require", "exports", "WoltLabSuite/Core/Component/Acl/Simple"], function (require, exports, Simple_1) {
    "use strict";
    class UiAclSimple {
        constructor(prefix, inputName) {
            (0, Simple_1.setup)(prefix, inputName);
        }
    }
    return UiAclSimple;
});
