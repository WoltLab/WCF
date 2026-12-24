/**
 * Sets the custom show order of the boxes on a page.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle all
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { fromInfallibleApiRequest } from "../Result";

export async function setBoxOrder(pageId: number, positions: Record<string, number[]>): Promise<void> {
  await fromInfallibleApiRequest(() => {
    return prepareRequest(`${window.WSC_RPC_API_URL}core/pages/${pageId}/box-order`).post({ positions }).fetchAsJson();
  });
}
