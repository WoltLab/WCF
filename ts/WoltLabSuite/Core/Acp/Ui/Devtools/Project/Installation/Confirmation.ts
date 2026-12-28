/**
 * Handles installing a project as a package.
 *
 * @author  Matthias Schmidt, Alexander Ebert
 * @copyright  2001-2026 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */

import { startDevtoolsInstallation } from "WoltLabSuite/Core/Acp/Component/Package/Installation";
import { installProject } from "WoltLabSuite/Core/Api/Devtools/Projects/InstallProject";
import { confirmationFactory } from "WoltLabSuite/Core/Component/Confirmation";
import { promiseMutex } from "WoltLabSuite/Core/Helper/PromiseMutex";
import { getPhrase } from "WoltLabSuite/Core/Language";
import { unescapeHTML } from "WoltLabSuite/Core/StringUtil";

async function installPackage(projectId: number, projectName: string): Promise<void> {
  const question = unescapeHTML(
    getPhrase("wcf.acp.devtools.project.installPackage.confirmMessage", {
      packageIdentifier: projectName,
    }),
  );
  if (!(await confirmationFactory().custom(question).withoutMessage())) {
    return;
  }

  const { queueID } = await installProject(projectId);

  await startDevtoolsInstallation(queueID, projectId);
}

/**
 * Initializes the confirmation to install a project as a package.
 */
export function init(projectId: number, projectName: string): void {
  const showConfirmation = promiseMutex(() => installPackage(projectId, projectName));

  document.querySelectorAll<HTMLElement>(".jsDevtoolsInstallPackage").forEach((element) => {
    element.addEventListener("click", (event) => {
      event.preventDefault();

      showConfirmation();
    });
  });
}
