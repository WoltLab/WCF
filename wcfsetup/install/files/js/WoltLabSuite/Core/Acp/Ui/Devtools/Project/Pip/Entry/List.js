/**
 * Handles the JavaScript part of the devtools project pip entry list.
 *
 * @author  Matthias Schmidt, Alexander Ebert
 * @copyright  2001-2026 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
define(["require", "exports", "WoltLabSuite/Core/Api/Devtools/Projects/DeletePipEntry", "WoltLabSuite/Core/Component/Confirmation", "WoltLabSuite/Core/Component/Snackbar", "WoltLabSuite/Core/Helper/PromiseMutex", "WoltLabSuite/Core/Language"], function (require, exports, DeletePipEntry_1, Confirmation_1, Snackbar_1, PromiseMutex_1, Language_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    async function confirmDelete(supportsDeleteInstruction) {
        const confirmation = (0, Confirmation_1.confirmationFactory)()
            .custom((0, Language_1.getPhrase)("wcf.acp.devtools.project.pip.entry.delete.confirmMessage"))
            .asDangerous()
            .withPrimaryLabel((0, Language_1.getPhrase)("wcf.dialog.button.primary.delete"));
        if (!supportsDeleteInstruction) {
            return {
                result: await confirmation.withoutMessage(),
                addDeleteInstruction: false,
            };
        }
        const { result, dialog } = await confirmation.withFormElements((dialog) => {
            dialog.content.innerHTML = `
      <dl>
        <dt></dt>
        <dd>
          <label>
            <input type="checkbox" name="addDeleteInstruction" checked>
            ${(0, Language_1.getPhrase)("wcf.acp.devtools.project.pip.entry.delete.addDeleteInstruction")}
          </label>
          <small>${(0, Language_1.getPhrase)("wcf.acp.devtools.project.pip.entry.delete.addDeleteInstruction.description")}</small>
        </dd>
      </dl>
    `;
        });
        return {
            result,
            addDeleteInstruction: dialog.content.querySelector('input[name="addDeleteInstruction"]').checked,
        };
    }
    async function deleteEntry(table, row, options) {
        const { result, addDeleteInstruction } = await confirmDelete(options.supportsDeleteInstruction);
        if (!result) {
            return;
        }
        await (0, DeletePipEntry_1.deletePipEntry)(options.projectId, options.pluginName, options.entryType, row.dataset.identifier, addDeleteInstruction);
        row.remove();
        (0, Snackbar_1.showDefaultSuccessSnackbar)();
        // The notice for an empty list is rendered by the server.
        if (table.tBodies[0].rows.length === 0) {
            window.location.reload();
        }
    }
    function setup(tableId, options) {
        const table = document.getElementById(tableId);
        table.querySelectorAll(".jsDeleteButton").forEach((button) => {
            button.addEventListener("click", (0, PromiseMutex_1.promiseMutex)(() => deleteEntry(table, button.closest("tr"), options)));
        });
    }
});
