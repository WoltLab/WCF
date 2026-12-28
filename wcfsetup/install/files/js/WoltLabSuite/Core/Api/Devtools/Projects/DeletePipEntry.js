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
define(["require", "exports", "WoltLabSuite/Core/Ajax/Backend", "../../Result"], function (require, exports, Backend_1, Result_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.deletePipEntry = deletePipEntry;
    async function deletePipEntry(projectId, pluginName, entryType, identifier, addDeleteInstruction) {
        await (0, Result_1.fromInfallibleApiRequest)(() => {
            return (0, Backend_1.prepareRequest)(`${window.WSC_RPC_API_URL}core/devtools/projects/${projectId}/delete-pip-entry`)
                .post({ pluginName, entryType, identifier, addDeleteInstruction })
                .fetchAsJson();
        });
    }
});
