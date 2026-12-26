/**
 * Searches for packages that can be installed from the package servers.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { ApiResult, apiResultFromError, apiResultFromValue } from "WoltLabSuite/Core/Api/Result";

export type Response = {
  count: number;
  template: string;
};

/**
 * Resolves to `undefined` if the request was aborted through `signal`.
 */
export async function searchPackages(query: string, signal: AbortSignal): Promise<ApiResult<Response> | undefined> {
  const url = new URL(`${window.WSC_RPC_API_URL}core/packages/search`);
  url.searchParams.set("query", query);

  const request = prepareRequest(url).get().disableLoadingIndicator();

  const abortController = request.getAbortController();
  signal.addEventListener("abort", () => abortController.abort(), { once: true });

  let response: Response | undefined;
  try {
    response = (await request.fetchAsJson()) as Response | undefined;
  } catch (e) {
    if (signal.aborted) {
      return undefined;
    }

    return apiResultFromError(e);
  }

  if (response === undefined) {
    return undefined;
  }

  return apiResultFromValue(response);
}
