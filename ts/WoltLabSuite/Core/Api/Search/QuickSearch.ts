/**
 * Searches while the user types in the page header.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { ApiResult, apiResultFromError, apiResultFromValue } from "WoltLabSuite/Core/Api/Result";

export type QuickSearchCount = {
  count: number;
  capped: boolean;
};

export type QuickSearchScope = {
  type: string;
  parameters: Record<string, string>;
};

export type QuickSearchResponse =
  | {
      status: "failed";
    }
  | {
      status: "ok";
      total: QuickSearchCount;
      suggestions: string[];
      didYouMean: { keyword: string; total: QuickSearchCount } | null;
      template: string;
    };

/**
 * Resolves to `undefined` if the request was aborted through `signal`.
 */
export async function quickSearch(
  query: string,
  scope: QuickSearchScope,
  signal: AbortSignal,
): Promise<ApiResult<QuickSearchResponse> | undefined> {
  const url = new URL(`${window.WSC_RPC_API_URL}core/search/quick`);
  url.searchParams.set("q", query);
  url.searchParams.set("type", scope.type);
  for (const [key, value] of Object.entries(scope.parameters)) {
    url.searchParams.set(`parameters[${key}]`, value);
  }

  const request = prepareRequest(url).get().allowCaching().disableLoadingIndicator();

  const abortController = request.getAbortController();
  if (signal.aborted) {
    return undefined;
  }
  signal.addEventListener("abort", () => abortController.abort(), { once: true });

  let response: QuickSearchResponse | undefined;
  try {
    response = (await request.fetchAsJson()) as QuickSearchResponse | undefined;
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
