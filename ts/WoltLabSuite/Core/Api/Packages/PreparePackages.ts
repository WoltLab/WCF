/**
 * Downloads packages including their requirements and creates the queue for their
 * installation or update.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { ApiResult, apiResultFromError, apiResultFromValue } from "WoltLabSuite/Core/Api/Result";

export type Action = "install" | "update";

export type AuthData = {
  /** Limits the preparation to the official package servers. */
  isStoreCode: boolean;
  /** Defaults to the Plugin-Store for a StoreCode and is required otherwise. */
  packageUpdateServerID?: number;
  password: string;
  saveCredentials: boolean;
  username: string;
};

export type Response =
  | {
      template: string;
      type: "authorizationRequired" | "conflict";
    }
  | {
      queueID: number | null;
      type: "queue";
    };

/**
 * `packages` maps the package identifier to the version, an empty string selects
 * the newest version. Resolves to `undefined` if the request was aborted by
 * leaving the page.
 *
 * Errors that are meant for the user are reported as the error code. Their
 * parameter is `unknownPackage` if a package is not available on any package
 * server and `preparation` for all other reasons.
 */
export async function preparePackages(
  action: Action,
  packages: Record<string, string>,
  authData?: AuthData,
): Promise<ApiResult<Response> | undefined> {
  const payload: Record<string, unknown> = { action, packages };
  if (authData !== undefined) {
    payload.authData = authData;
  }

  let response: Response | undefined;
  try {
    response = (await prepareRequest(`${window.WSC_RPC_API_URL}core/packages/prepare`).post(payload).fetchAsJson()) as
      Response | undefined;
  } catch (e) {
    return apiResultFromError(e);
  }

  if (response === undefined) {
    return undefined;
  }

  return apiResultFromValue(response);
}
