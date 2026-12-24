/**
 * Searches for the objects that can be displayed by a page.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle all
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { fromInfallibleApiRequest } from "../Result";

export type PageObject = {
  description?: string;
  image: string | [string, boolean];
  link: string;
  objectID: number;
  title: string;
};

export function searchPageObjects(pageId: number, query: string): Promise<PageObject[]> {
  const url = new URL(`${window.WSC_RPC_API_URL}core/pages/${pageId}/objects`);
  url.searchParams.set("query", query);

  return fromInfallibleApiRequest(() => {
    return prepareRequest(url.toString()).get().fetchAsJson();
  });
}
