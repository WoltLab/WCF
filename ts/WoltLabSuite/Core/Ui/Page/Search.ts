/**
 * @woltlabExcludeBundle all
 */

import { DialogCallbackObject, DialogCallbackSetup } from "../Dialog/Data";
import DomUtil from "../../Dom/Util";
import { getPhrase } from "WoltLabSuite/Core/Language";
import * as StringUtil from "../../StringUtil";
import UiDialog from "../Dialog";
import { PageSearchResult, searchPages } from "../../Api/Pages/SearchPages";

type CallbackSelect = (value: string) => void;

class UiPageSearch implements DialogCallbackObject {
  private callbackSelect?: CallbackSelect = undefined;
  private resultContainer?: HTMLElement = undefined;
  private resultList?: HTMLOListElement = undefined;
  private searchInput?: HTMLInputElement = undefined;

  open(callbackSelect: CallbackSelect): void {
    this.callbackSelect = callbackSelect;

    UiDialog.open(this);
  }

  private async search(event: Event): Promise<void> {
    event.preventDefault();

    const inputContainer = this.searchInput!.parentNode as HTMLElement;

    const value = this.searchInput!.value.trim();
    if (value.length < 3) {
      DomUtil.innerError(inputContainer, getPhrase("wcf.page.search.error.tooShort"));
      return;
    } else {
      DomUtil.innerError(inputContainer, false);
    }

    this.buildList(await searchPages(value));
  }

  private click(event: MouseEvent): void {
    event.preventDefault();

    const page = event.currentTarget as HTMLElement;
    const pageTitle = page.querySelector("h3")!;

    this.callbackSelect!(page.dataset.pageId! + "#" + pageTitle.textContent.replace(/['"]/g, ""));

    UiDialog.close(this);
  }

  private buildList(pages: PageSearchResult[]): void {
    const html = pages
      .map((page) => {
        const name = StringUtil.escapeHTML(page.name);
        const displayLink = StringUtil.escapeHTML(page.displayLink);

        return `<li>
          <div class="containerHeadline pointer" data-page-id="${page.pageID}">
            <h3>${name}</h3>
            <small>${displayLink}</small>
          </div>
        </li>`;
      })
      .join("");

    this.resultList!.innerHTML = html;

    DomUtil[html ? "show" : "hide"](this.resultContainer!);

    if (html) {
      this.resultList!.querySelectorAll(".containerHeadline").forEach((item: HTMLElement) => {
        item.addEventListener("click", (ev) => this.click(ev));
      });
    } else {
      DomUtil.innerError(this.searchInput!.parentElement!, getPhrase("wcf.page.search.error.noResults"));
    }
  }

  _dialogSetup(): ReturnType<DialogCallbackSetup> {
    return {
      id: "wcfUiPageSearch",
      options: {
        onSetup: () => {
          this.searchInput = document.getElementById("wcfUiPageSearchInput") as HTMLInputElement;
          this.searchInput.addEventListener("keydown", (event) => {
            if (event.key === "Enter") {
              void this.search(event);
            }
          });

          this.searchInput.nextElementSibling!.addEventListener("click", (ev) => void this.search(ev));

          this.resultContainer = document.getElementById("wcfUiPageSearchResultContainer") as HTMLElement;
          this.resultList = document.getElementById("wcfUiPageSearchResultList") as HTMLOListElement;
        },
        onShow: () => {
          this.searchInput!.focus();
        },
        title: getPhrase("wcf.page.search"),
      },
      source: `<div class="section">
        <dl>
          <dt><label for="wcfUiPageSearchInput">${getPhrase("wcf.page.search.name")}</label></dt>
          <dd>
            <div class="inputAddon">
              <input type="text" id="wcfUiPageSearchInput" class="long">
              <button type="button" class="button inputSuffix"><fa-icon name="search" solid></fa-icon></button>
            </div>
          </dd>
        </dl>
      </div>
      <section id="wcfUiPageSearchResultContainer" class="section" style="display: none;">
        <header class="sectionHeader">
          <h2 class="sectionTitle">${getPhrase("wcf.page.search.results")}</h2>
        </header>
        <ol id="wcfUiPageSearchResultList" class="containerList"></ol>
      </section>`,
    };
  }
}

let uiPageSearch: UiPageSearch | undefined = undefined;

function getUiPageSearch(): UiPageSearch {
  if (uiPageSearch === undefined) {
    uiPageSearch = new UiPageSearch();
  }

  return uiPageSearch;
}

export function open(callbackSelect: CallbackSelect): void {
  getUiPageSearch().open(callbackSelect);
}
