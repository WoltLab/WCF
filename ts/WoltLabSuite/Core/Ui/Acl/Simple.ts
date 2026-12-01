/**
 * @deprecated 6.3 Use `WoltLabSuite/Core/Component/Acl/Simple` instead.
 * @woltlabExcludeBundle all
 */

import { setup } from "WoltLabSuite/Core/Component/Acl/Simple";

class UiAclSimple {
  constructor(prefix?: string, inputName?: string) {
    setup(prefix, inputName);
  }
}

export = UiAclSimple;
