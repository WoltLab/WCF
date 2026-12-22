/**
 * The search scopes of the page header, shown as a row of chips. Each scope is a button with
 * `data-object-type`, `data-extended-link` and optionally `data-parameters` (JSON). Apps add
 * scoped entries through the template variable `$__searchTypesScoped`, still as links for the
 * classic page header, which are turned into buttons.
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
    function readParameters(scope) {
        const parameters = {};
        try {
            const data = JSON.parse(scope.dataset.parameters || "");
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
    function upgradeLink(link) {
        const button = document.createElement("button");
        button.type = "button";
        button.classList.add("pageHeaderSearchPanel__scope");
        for (const [key, value] of Object.entries(link.dataset)) {
            button.dataset[key] = value;
        }
        button.append(...link.childNodes);
        link.replaceWith(button);
        return button;
    }
    class Scopes {
        #extendedLink;
        #selected;
        constructor(container, objectType, onChange) {
            const scopes = Array.from(container.querySelectorAll("[data-object-type]")).map((element) => element instanceof HTMLAnchorElement ? upgradeLink(element) : element);
            this.#extendedLink = container.querySelector(".pageHeaderSearchPanel__extendedLink");
            for (const scope of scopes) {
                scope.setAttribute("aria-pressed", "false");
                scope.addEventListener("click", () => {
                    if (scope !== this.#selected) {
                        this.#select(scope);
                        onChange();
                    }
                });
            }
            // The first scope of the object type wins, scoped entries come before the types.
            this.#selected =
                scopes.find((scope) => scope.dataset.objectType === objectType) ??
                    scopes.find((scope) => scope.dataset.objectType === "everywhere") ??
                    scopes[0];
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
        #select(scope) {
            this.#selected.parentElement?.classList.remove("active");
            this.#selected.setAttribute("aria-pressed", "false");
            this.#selected = scope;
            scope.parentElement?.classList.add("active");
            scope.setAttribute("aria-pressed", "true");
            if (this.#extendedLink !== null && scope.dataset.extendedLink) {
                this.#extendedLink.href = scope.dataset.extendedLink;
            }
        }
    }
    exports.Scopes = Scopes;
});
