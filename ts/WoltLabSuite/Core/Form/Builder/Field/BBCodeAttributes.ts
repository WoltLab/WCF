/**
 * Manages the attributes of a bbcode as a list of rows. The position of a row
 * is the number of the attribute.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */

import DomChangeListener from "WoltLabSuite/Core/Dom/Change/Listener";
import { getPhrase } from "WoltLabSuite/Core/Language";

type Attribute = {
  attributeHtml: string;
  validationPattern: string;
  required: 0 | 1;
  useText: 0 | 1;
  invalidProperties: string[];
};

class BBCodeAttributes {
  readonly #addButton: HTMLElement;
  readonly #list: HTMLElement;
  readonly #template: HTMLTemplateElement;

  constructor(list: HTMLElement) {
    this.#list = list;
    this.#addButton = document.getElementById(`${list.id}_add`)!;
    this.#template = document.getElementById(`${list.id}_template`) as HTMLTemplateElement;

    (JSON.parse(list.dataset.attributes!) as Attribute[]).forEach((attribute) => this.#createRow(attribute));
    this.#updateRows();

    this.#addButton.addEventListener("click", () => {
      const row = this.#createRow();
      this.#updateRows();

      row.querySelector<HTMLInputElement>("[data-property]")!.focus();
    });
  }

  #createRow(attribute?: Attribute): HTMLElement {
    const row = document.createElement("div");
    row.classList.add("bbcodeAttributeList__item");
    row.setAttribute("role", "group");
    row.append(this.#template.content.cloneNode(true));

    row.querySelector(".bbcodeAttributeList__remove")!.addEventListener("click", () => {
      const sibling = row.nextElementSibling ?? row.previousElementSibling;

      row.remove();
      this.#updateRows();

      (sibling?.querySelector<HTMLElement>("[data-property]") ?? this.#addButton).focus();
    });

    if (attribute !== undefined) {
      this.#setValues(row, attribute);
    }

    this.#list.append(row);

    return row;
  }

  #setValues(row: HTMLElement, attribute: Attribute): void {
    this.#getInput(row, "attributeHtml").value = attribute.attributeHtml;
    this.#getInput(row, "validationPattern").value = attribute.validationPattern;
    this.#getInput(row, "required").checked = attribute.required === 1;
    this.#getInput(row, "useText").checked = attribute.useText === 1;

    attribute.invalidProperties.forEach((property) => {
      const input = this.#getInput(row, property);
      input.setAttribute("aria-invalid", "true");
      input.setAttribute("aria-errormessage", `${this.#list.id}Error`);
      input.closest(".formField")!.classList.add("formError");
    });
  }

  #getInput(row: HTMLElement, property: string): HTMLInputElement {
    return row.querySelector<HTMLInputElement>(`[data-property="${property}"]`)!;
  }

  /**
   * Numbers the rows consecutively, the number is part of the title and of the
   * names and ids of the input elements.
   */
  #updateRows(): void {
    Array.from(this.#list.children).forEach((row, attributeNumber) => {
      const title = row.querySelector(".bbcodeAttributeList__title")!;
      title.id = `${this.#list.id}_${attributeNumber}_title`;
      title.textContent = getPhrase("wcf.acp.bbcode.numberedAttribute", { attributeNumber });
      row.setAttribute("aria-labelledby", title.id);

      row.querySelectorAll<HTMLInputElement>("[data-property]").forEach((input) => {
        const property = input.dataset.property!;

        input.id = `${this.#list.id}_${attributeNumber}_${property}`;
        input.name = `${this.#list.id}[${attributeNumber}][${property}]`;

        const label = input.closest(".formField")!.querySelector("label")!;
        label.htmlFor = input.id;
      });
    });

    DomChangeListener.trigger();
  }
}

export function setup(list: HTMLElement): void {
  new BBCodeAttributes(list);
}
