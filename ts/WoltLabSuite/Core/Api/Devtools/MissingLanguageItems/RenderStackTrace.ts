/**
 * Gets the html code of the stack trace of a missing language item log entry.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { fromInfallibleApiRequest } from "../../Result";

type Response = {
  template: string;
};

export function renderStackTrace(itemId: number): Promise<Response> {
  return fromInfallibleApiRequest(() => {
    return prepareRequest(`${window.WSC_RPC_API_URL}core/devtools/missing-language-items/${itemId}/stack-trace`)
      .get()
      .fetchAsJson();
  });
}
