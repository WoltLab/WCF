/**
 * Syncs a single target of a package installation plugin from a devtools project
 * into the installation.
 *
 * @author    Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license   GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since     6.3
 * @woltlabExcludeBundle all
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { ApiResult, apiResultFromError, apiResultFromValue } from "../../Result";

type Response = {
  /** The work has been split, the same target must be synced again. */
  invokeAgain: boolean;
  timeElapsed: string;
};

/**
 * Resolves to `undefined` if the request was aborted by leaving the page.
 */
export async function syncPackageInstallationPlugin(
  projectId: number,
  pluginName: string,
  target: string,
  allowUnsafe: boolean,
): Promise<ApiResult<Response> | undefined> {
  let response: Response | undefined;
  try {
    response = (await prepareRequest(`${window.WSC_RPC_API_URL}core/devtools/projects/${projectId}/sync`)
      .post({ pluginName, target, allowUnsafe })
      .fetchAsJson()) as Response | undefined;
  } catch (e) {
    return apiResultFromError(e);
  }

  if (response === undefined) {
    return undefined;
  }

  return apiResultFromValue(response);
}
