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

import * as Core from "WoltLabSuite/Core/Core";
import { QuickSearchScope } from "WoltLabSuite/Core/Api/Search/QuickSearch";

function readParameters(link: HTMLAnchorElement): Record<string, string> {
  const parameters: Record<string, string> = {};

  try {
    const data = JSON.parse(link.dataset.parameters || "");
    if (Core.isPlainObject(data)) {
      for (const [key, value] of Object.entries(data)) {
        parameters[key] = String(value);
      }
    }
  } catch {
    // Ignore JSON parsing failure.
  }

  return parameters;
}

export class Scopes {
  readonly #extendedLink: HTMLAnchorElement | null;
  #selected: HTMLAnchorElement;

  constructor(container: HTMLElement, objectType: string, onChange: () => void) {
    const links = Array.from(container.querySelectorAll<HTMLAnchorElement>("a[data-object-type]"));
    this.#extendedLink = container.querySelector<HTMLAnchorElement>(".pageHeaderSearchExtendedLink");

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

  getSelected(): QuickSearchScope {
    return {
      type: this.#selected.dataset.objectType!,
      parameters: readParameters(this.#selected),
    };
  }

  /**
   * Returns the parameters for the search page, as the former scope dropdown did.
   */
  getSubmitParameters(): Array<[string, string]> {
    const scope = this.getSelected();
    const parameters: Array<[string, string]> = Object.entries(scope.parameters);
    if (scope.type !== "everywhere") {
      parameters.push(["type", scope.type]);
    }

    return parameters;
  }

  #select(link: HTMLAnchorElement): void {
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
