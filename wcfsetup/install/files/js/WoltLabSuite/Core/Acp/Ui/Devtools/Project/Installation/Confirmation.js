/**
 * Handles installing a project as a package.
 *
 * @author  Matthias Schmidt, Alexander Ebert
 * @copyright  2001-2026 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
define(["require", "exports", "WoltLabSuite/Core/Acp/Component/Package/Installation", "WoltLabSuite/Core/Api/Devtools/Projects/InstallProject", "WoltLabSuite/Core/Component/Confirmation", "WoltLabSuite/Core/Helper/PromiseMutex", "WoltLabSuite/Core/Language", "WoltLabSuite/Core/StringUtil"], function (require, exports, Installation_1, InstallProject_1, Confirmation_1, PromiseMutex_1, Language_1, StringUtil_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.init = init;
    async function installPackage(projectId, projectName) {
        const question = (0, StringUtil_1.unescapeHTML)((0, Language_1.getPhrase)("wcf.acp.devtools.project.installPackage.confirmMessage", {
            packageIdentifier: projectName,
        }));
        if (!(await (0, Confirmation_1.confirmationFactory)().custom(question).withoutMessage())) {
            return;
        }
        const { queueID } = await (0, InstallProject_1.installProject)(projectId);
        await (0, Installation_1.startDevtoolsInstallation)(queueID, projectId);
    }
    /**
     * Initializes the confirmation to install a project as a package.
     */
    function init(projectId, projectName) {
        const showConfirmation = (0, PromiseMutex_1.promiseMutex)(() => installPackage(projectId, projectName));
        document.querySelectorAll(".jsDevtoolsInstallPackage").forEach((element) => {
            element.addEventListener("click", (event) => {
                event.preventDefault();
                showConfirmation();
            });
        });
    }
});
