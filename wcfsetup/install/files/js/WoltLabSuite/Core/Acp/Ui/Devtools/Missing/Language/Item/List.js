/**
 * Handles the actions of the missing language item log.
 *
 * @author  Matthias Schmidt, Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 5.4
 */
define(["require", "exports", "WoltLabSuite/Core/Api/Devtools/MissingLanguageItems/ClearMissingLanguageItems", "WoltLabSuite/Core/Api/Devtools/MissingLanguageItems/DeleteResolvedMissingLanguageItems", "WoltLabSuite/Core/Api/Devtools/MissingLanguageItems/RenderStackTrace", "WoltLabSuite/Core/Component/Confirmation", "WoltLabSuite/Core/Component/Dialog", "WoltLabSuite/Core/Component/Snackbar", "WoltLabSuite/Core/Helper/PromiseMutex", "WoltLabSuite/Core/Helper/Selector", "WoltLabSuite/Core/Language"], function (require, exports, ClearMissingLanguageItems_1, DeleteResolvedMissingLanguageItems_1, RenderStackTrace_1, Confirmation_1, Dialog_1, Snackbar_1, PromiseMutex_1, Selector_1, Language_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    async function showStackTrace(button) {
        const itemId = parseInt(button.closest("tr").dataset.objectId);
        const { template } = await (0, RenderStackTrace_1.renderStackTrace)(itemId);
        const dialog = (0, Dialog_1.dialogFactory)().fromHtml(template).withoutControls();
        dialog.show((0, Language_1.getPhrase)("wcf.acp.devtools.missingLanguageItem.stackTrace"));
    }
    async function deleteEntries(confirmMessage, callback) {
        const result = await (0, Confirmation_1.confirmationFactory)().custom(confirmMessage).withoutMessage();
        if (!result) {
            return;
        }
        await callback();
        (0, Snackbar_1.showDefaultSuccessSnackbar)().addEventListener("snackbar:close", () => {
            window.location.reload();
        });
    }
    function setup() {
        (0, Selector_1.wheneverFirstSeen)(".jsStackTraceButton", (button) => {
            button.addEventListener("click", (0, PromiseMutex_1.promiseMutex)(() => showStackTrace(button)));
        });
        document.querySelector(".jsClearMissingLanguageItems")?.addEventListener("click", (0, PromiseMutex_1.promiseMutex)(() => deleteEntries((0, Language_1.getPhrase)("wcf.acp.devtools.missingLanguageItem.clearLog.confirmMessage"), ClearMissingLanguageItems_1.clearMissingLanguageItems)));
        document.querySelector(".jsDeleteResolvedMissingLanguageItems")?.addEventListener("click", (0, PromiseMutex_1.promiseMutex)(() => deleteEntries((0, Language_1.getPhrase)("wcf.acp.devtools.missingLanguageItem.clearExistingLog.confirmMessage"), DeleteResolvedMissingLanguageItems_1.deleteResolvedMissingLanguageItems)));
    }
});
