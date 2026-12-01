/**
 * Retrieves the latest notifications of the active user for the user menu.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { fromInfallibleApiRequest } from "../../Result";
import type { UserMenuData } from "WoltLabSuite/Core/Ui/User/Menu/Data/Provider";

type Response = {
  items: UserMenuData[];
  totalCount: number;
};

export function getUserMenuItems(): Promise<Response> {
  return fromInfallibleApiRequest(() => {
    return prepareRequest(`${window.WSC_RPC_API_URL}core/users/notifications/user-menu-items`)
      .get()
      .disableLoadingIndicator()
      .fetchAsJson();
  });
}
