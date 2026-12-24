/**
 * Suggests the custom URLs of a new page based on its name.
 *
 * @author  Marcel Werk
 * @copyright  2001-2026 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
define(["require", "exports"], function (require, exports) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    const CUSTOM_URL_PREFIX = "page_customURL";
    function setup() {
        const name = document.getElementById("page_name");
        name.addEventListener("blur", () => {
            const customUrl = name.value
                .toLowerCase()
                .replace(/ /g, "-")
                .replace(/[^a-z0-9-]/g, "");
            if (customUrl === "") {
                return;
            }
            document.querySelectorAll(`input[name^="${CUSTOM_URL_PREFIX}"]`).forEach((input) => {
                if (input.value !== "") {
                    return;
                }
                // The fields of multilingual pages are suffixed with the language code.
                const languageCode = input.name.substring(CUSTOM_URL_PREFIX.length + 1);
                input.value = languageCode === "" ? customUrl : `${customUrl}-${languageCode}`;
            });
        });
    }
});
