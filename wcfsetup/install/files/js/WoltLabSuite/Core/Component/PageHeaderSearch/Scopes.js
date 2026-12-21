/**
 * The search scopes of the page header, shown as a row of chips. Each scope is a link with
 * `data-object-type`, `data-extended-link` and optionally `data-parameters` (JSON), apps add
 * scoped entries through the template variable `$__searchTypesScoped`.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */
define(["require", "exports", "tslib", "WoltLabSuite/Core/Core"], function (require, exports, tslib_1, Core) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.Scopes = void 0;
    Core = tslib_1.__importStar(Core);
    function readParameters(link) {
        const parameters = {};
        try {
            const data = JSON.parse(link.dataset.parameters || "");
            if (Core.isPlainObject(data)) {
                for (const [key, value] of Object.entries(data)) {
                    parameters[key] = String(value);
                }
            }
        }
        catch {
            // Ignore JSON parsing failure.
        }
        return parameters;
    }
    class Scopes {
        #extendedLink;
        #selected;
        constructor(container, objectType, onChange) {
            const links = Array.from(container.querySelectorAll("a[data-object-type]"));
            this.#extendedLink = container.querySelector(".pageHeaderSearchExtendedLink");
            for (const link of links) {
                link.setAttribute("role", "button");
                link.setAttribute("aria-pressed", "false");
                link.addEventListener("click", (event) => {
                    event.preventDefault();
                    if (link !== this.#selected) {
                        this.#select(link);
                        onChange();
                    }
                });
            }
            // The first link of the object type wins, scoped entries come before the types.
            this.#selected =
                links.find((link) => link.dataset.objectType === objectType) ??
                    links.find((link) => link.dataset.objectType === "everywhere") ??
                    links[0];
            this.#select(this.#selected);
        }
        getSelected() {
            return {
                type: this.#selected.dataset.objectType,
                parameters: readParameters(this.#selected),
            };
        }
        /**
         * Returns the parameters for the search page, as the former scope dropdown did.
         */
        getSubmitParameters() {
            const scope = this.getSelected();
            const parameters = Object.entries(scope.parameters);
            if (scope.type !== "everywhere") {
                parameters.push(["type", scope.type]);
            }
            return parameters;
        }
        #select(link) {
            this.#selected.parentElement?.classList.remove("active");
            this.#selected.setAttribute("aria-pressed", "false");
            this.#selected = link;
            link.parentElement?.classList.add("active");
            link.setAttribute("aria-pressed", "true");
            if (this.#extendedLink !== null && link.dataset.extendedLink) {
                this.#extendedLink.href = link.dataset.extendedLink;
            }
        }
    }
    exports.Scopes = Scopes;
});
