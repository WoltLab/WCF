/**
 * Shows an error message provided by the server that is meant for the user.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
define(["require", "exports", "WoltLabSuite/Core/Component/Dialog", "WoltLabSuite/Core/Language"], function (require, exports, Dialog_1, Language_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.showErrorMessage = showErrorMessage;
    function showErrorMessage(message) {
        const content = document.createElement("p");
        content.textContent = message;
        (0, Dialog_1.dialogFactory)().fromElement(content).asAlert().show((0, Language_1.getPhrase)("wcf.global.error.title"));
    }
});
