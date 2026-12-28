/**
 * Deletes an entry of a package installation plugin from the installation and
 * from the XML file of the devtools project.
 *
 * @author    Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license   GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since     6.3
 * @woltlabExcludeBundle all
 */

import { prepareRequest } from "WoltLabSuite/Core/Ajax/Backend";
import { fromInfallibleApiRequest } from "../../Result";

export async function deletePipEntry(
  projectId: number,
  pluginName: string,
  entryType: string | null,
  identifier: string,
  addDeleteInstruction: boolean,
): Promise<void> {
  await fromInfallibleApiRequest(() => {
    return prepareRequest(`${window.WSC_RPC_API_URL}core/devtools/projects/${projectId}/delete-pip-entry`)
      .post({ pluginName, entryType, identifier, addDeleteInstruction })
      .fetchAsJson();
  });
}
