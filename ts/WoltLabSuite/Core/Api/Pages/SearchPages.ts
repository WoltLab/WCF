/**
 * Searches for pages by their internal name.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle all
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { fromInfallibleApiRequest } from "../Result";

export type PageSearchResult = {
  displayLink: string;
  name: string;
  pageID: number;
};

export function searchPages(query: string): Promise<PageSearchResult[]> {
  const url = new URL(`${window.WSC_RPC_API_URL}core/pages/search`);
  url.searchParams.set("query", query);

  return fromInfallibleApiRequest(() => {
    return prepareRequest(url.toString()).get().fetchAsJson();
  });
}
