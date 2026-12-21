/**
 * The panel below the search field of the `system_pageHeader`: scope chips, recent
 * searches, keyword suggestions, live results and search tips.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */

import DomUtil from "WoltLabSuite/Core/Dom/Util";
import { getPhrase } from "WoltLabSuite/Core/Language";
import { quickSearch, QuickSearchResponse } from "WoltLabSuite/Core/Api/Search/QuickSearch";
import { Combobox } from "./Combobox";
import * as RecentSearches from "./RecentSearches";
import { Scopes } from "./Scopes";

/**
 * Minimum length of a query before live results are requested.
 */
const TRIGGER_LENGTH = 3;

/**
 * Pause after the last keystroke before live results are requested, in milliseconds.
 */
const DELAY = 300;

type OkResponse = Extract<QuickSearchResponse, { status: "ok" }>;

let search: HTMLElement;
let form: HTMLFormElement;
let input: HTMLInputElement;
let panel: HTMLElement;
let listbox: HTMLElement;
let status: HTMLElement;
let recentSection: HTMLElement | null;
let scopes: Scopes;

let timer: number | undefined = undefined;
let abortController: AbortController | undefined = undefined;
let requestToken = 0;

function getQuery(): string {
  return input.value.trim();
}

/**
 * Phrases escape their parameters for HTML, attributes need the plain text.
 */
function getPhraseAsText(key: string, parameters: object = {}): string {
  const element = document.createElement("div");
  element.innerHTML = getPhrase(key, parameters);

  return element.textContent ?? "";
}

function createIcon(name: string): HTMLElement {
  const icon = document.createElement("fa-icon");
  icon.setIcon(name);

  return icon;
}

function buildSearchUrl(query: string, additionalParameters: Array<[string, string]> = []): string {
  const url = new URL(form.action);
  url.search += url.search !== "" ? "&" : "?";
  url.search += new URLSearchParams([
    ["q", query],
    ...scopes.getSubmitParameters(),
    ...additionalParameters,
  ]).toString();

  return url.toString();
}

function submit(query: string): void {
  RecentSearches.add(query);
  window.location.href = buildSearchUrl(query.trim());
}

function abortPendingRequest(): void {
  window.clearTimeout(timer);
  abortController?.abort();
  abortController = undefined;
  panel.classList.remove("pageHeaderSearchPanel--loading");
}

/**
 * Shows a message in the visible status area, or only announces it to assistive technology.
 */
function setStatus(html: string, visible: boolean): void {
  status.innerHTML = html;
  status.classList.toggle("pageHeaderSearchStatus--visible", visible && html !== "");
}

function createGroup(title: string): HTMLElement {
  const group = document.createElement("div");
  group.classList.add("pageHeaderSearchGroup");
  group.setAttribute("role", "group");

  const heading = document.createElement("div");
  heading.classList.add("pageHeaderSearchSection__title");
  heading.setAttribute("role", "presentation");
  heading.textContent = title;
  group.setAttribute("aria-labelledby", DomUtil.identify(heading));
  group.append(heading);

  return group;
}

/**
 * A recent search or a keyword suggestion. The secondary button sits beside the option,
 * options must not contain interactive elements. Keyboard users reach its action through
 * ArrowRight (suggestion) or Delete (recent search).
 */
function createKeywordRow(keyword: string, kind: "recent" | "suggestion", query: string): HTMLElement {
  const row = document.createElement("div");
  row.classList.add("pageHeaderSearchKeywordRow");
  row.setAttribute("role", "none");

  const option = document.createElement("div");
  option.classList.add("pageHeaderSearchOption", "pageHeaderSearchKeywordOption");
  option.setAttribute("role", "option");
  option.dataset.keyword = keyword;
  option.dataset[kind] = "";
  option.append(createIcon(kind === "recent" ? "clock-rotate-left" : "magnifying-glass"));

  const label = document.createElement("span");
  label.classList.add("pageHeaderSearchKeywordOption__label");
  if (kind === "suggestion" && keyword.toLowerCase().startsWith(query.toLowerCase())) {
    const completion = document.createElement("b");
    completion.textContent = keyword.slice(query.length);
    label.append(keyword.slice(0, query.length), completion);
  } else {
    label.textContent = keyword;
  }
  option.append(label);

  const button = document.createElement("button");
  button.type = "button";
  button.tabIndex = -1;
  button.classList.add("pageHeaderSearchKeywordRow__action");
  button.setAttribute("aria-hidden", "true");
  if (kind === "recent") {
    button.title = getPhraseAsText("wcf.search.quick.recent.remove", { query: keyword });
    button.append(createIcon("xmark"));
    button.addEventListener("click", () => removeRecentSearch(keyword));
  } else {
    button.title = getPhraseAsText("wcf.search.quick.suggestion.fill", { keyword });
    button.append(createIcon("arrow-turn-up"));
    button.addEventListener("click", () => setQuery(keyword));
  }

  row.append(option, button);

  return row;
}

function renderEmpty(): void {
  abortPendingRequest();
  setStatus("", false);
  listbox.replaceChildren();

  const recentSearches = RecentSearches.list();
  if (recentSection !== null) {
    recentSection.hidden = recentSearches.length === 0;

    if (recentSearches.length > 0) {
      const group = document.createElement("div");
      group.classList.add("pageHeaderSearchGroup");
      group.setAttribute("role", "group");
      group.setAttribute(
        "aria-label",
        recentSection.querySelector(".pageHeaderSearchSection__title > span")!.textContent,
      );
      for (const recentSearch of recentSearches) {
        group.append(createKeywordRow(recentSearch, "recent", ""));
      }
      listbox.append(group);
    }
  }

  combobox.refresh();
}

function renderResults(query: string, response: OkResponse): void {
  if (recentSection !== null) {
    recentSection.hidden = true;
  }
  listbox.replaceChildren();

  if (response.suggestions.length > 0) {
    const group = createGroup(getPhrase("wcf.search.quick.suggestions"));
    for (const suggestion of response.suggestions) {
      group.append(createKeywordRow(suggestion, "suggestion", query));
    }
    listbox.append(group);
  }

  if (response.template !== "") {
    const group = createGroup(getPhrase("wcf.search.quick.results"));
    group.append(DomUtil.createFragmentFromHtml(response.template));

    const showAll = document.createElement("a");
    showAll.href = buildSearchUrl(query, [["sortField", "relevance"]]);
    showAll.classList.add("pageHeaderSearchOption", "pageHeaderSearchShowAll");
    showAll.setAttribute("role", "option");
    showAll.tabIndex = -1;
    const label = document.createElement("span");
    label.innerHTML = getPhrase("wcf.search.quick.showAll", {
      count: response.total.count,
      capped: response.total.capped,
      query,
    });
    showAll.append(label, createIcon("arrow-right"));
    group.append(showAll);

    listbox.append(group);

    setStatus(getPhrase("wcf.search.quick.status", response.total), false);
  } else {
    renderNoResults(query, response);
  }

  combobox.refresh();
}

function renderNoResults(query: string, response: OkResponse): void {
  const title = document.createElement("p");
  title.classList.add("pageHeaderSearchStatus__title");
  title.innerHTML = getPhrase("wcf.search.quick.noResults", { query });

  const description = document.createElement("p");
  description.classList.add("pageHeaderSearchStatus__description");
  description.innerHTML = getPhrase("wcf.search.quick.noResults.description");

  status.replaceChildren(title, description);

  if (response.didYouMean !== null) {
    const { keyword, total } = response.didYouMean;

    const didYouMean = document.createElement("p");
    didYouMean.classList.add("pageHeaderSearchDidYouMean");

    const label = document.createElement("span");
    label.innerHTML = getPhrase("wcf.search.quick.didYouMean");

    const button = document.createElement("button");
    button.type = "button";
    button.classList.add("pageHeaderSearchDidYouMean__button");
    button.textContent = keyword;
    button.addEventListener("click", () => setQuery(keyword));

    const count = document.createElement("span");
    count.classList.add("pageHeaderSearchDidYouMean__count");
    count.innerHTML = getPhrase("wcf.search.quick.status", total);

    didYouMean.append(label, " ", button, " ", count);
    status.append(didYouMean);
  }

  status.classList.add("pageHeaderSearchStatus--visible");
}

function renderMessage(phrase: string): void {
  if (recentSection !== null) {
    recentSection.hidden = true;
  }
  listbox.replaceChildren();
  setStatus(getPhrase(phrase), true);
  combobox.refresh();
}

async function runSearch(query: string): Promise<void> {
  abortPendingRequest();

  const controller = new AbortController();
  abortController = controller;
  const token = ++requestToken;
  panel.classList.add("pageHeaderSearchPanel--loading");

  let result: Awaited<ReturnType<typeof quickSearch>>;
  try {
    result = await quickSearch(query, scopes.getSelected(), controller.signal);
  } catch {
    if (token === requestToken) {
      panel.classList.remove("pageHeaderSearchPanel--loading");
      renderMessage("wcf.search.quick.error");
    }
    return;
  }

  // A newer request superseded this one, or it was aborted.
  if (token !== requestToken || result === undefined) {
    return;
  }

  panel.classList.remove("pageHeaderSearchPanel--loading");
  abortController = undefined;

  if (!result.ok) {
    renderMessage(result.error.code === "flood" ? "wcf.search.quick.flood" : "wcf.search.quick.error");
    return;
  }

  const response = result.value;
  if (response.status === "failed") {
    renderMessage("wcf.search.quick.error");
    return;
  }

  if (getQuery() === query) {
    renderResults(query, response);
  }
}

function update(immediately: boolean): void {
  window.clearTimeout(timer);

  const query = getQuery();
  // Counts code points like `mb_strlen()` on the server, `length` counts UTF-16 units.
  if (Array.from(query).length < TRIGGER_LENGTH) {
    renderEmpty();
    return;
  }

  if (immediately) {
    void runSearch(query);
  } else {
    timer = window.setTimeout(() => void runSearch(query), DELAY);
  }
}

/**
 * Puts a keyword into the field and refreshes the results without submitting.
 */
function setQuery(value: string): void {
  input.value = value;
  input.focus();
  input.setSelectionRange(value.length, value.length);
  update(true);
}

function removeRecentSearch(query: string): void {
  RecentSearches.remove(query);
  renderEmpty();
  input.focus();
}

let combobox: Combobox;

export function setup(objectType: string): void {
  const element = document.getElementById("pageHeaderSearch");
  const panelElement = document.getElementById("pageHeaderSearchPanel");
  if (element === null || panelElement === null) {
    return;
  }

  search = element;
  panel = panelElement;
  input = document.getElementById("pageHeaderSearchInput") as HTMLInputElement;
  form = input.form!;
  listbox = document.getElementById("pageHeaderSearchListbox")!;
  status = panel.querySelector(".pageHeaderSearchStatus")!;
  recentSection = panel.querySelector(".pageHeaderSearchRecent");

  scopes = new Scopes(panel.querySelector(".pageHeaderSearchScopes")!, objectType, () => {
    input.focus();
    update(true);
  });

  combobox = new Combobox(input, listbox, {
    activate(option, event) {
      if (option instanceof HTMLAnchorElement) {
        RecentSearches.add(getQuery());
        // Clicks navigate on their own, which keeps opening links in a new tab working.
        if (event === undefined) {
          window.location.href = option.href;
        }
      } else if (option.dataset.keyword !== undefined) {
        submit(option.dataset.keyword);
      }
    },
    fill(option) {
      setQuery(option.dataset.keyword!);
    },
    remove(option) {
      removeRecentSearch(option.dataset.keyword!);
    },
  });

  input.addEventListener("input", () => update(false));

  form.addEventListener("submit", (event) => {
    event.preventDefault();
    abortPendingRequest();
    submit(input.value);
  });

  panel.querySelector(".pageHeaderSearchRecent__clear")?.addEventListener("click", () => {
    RecentSearches.clear();
    renderEmpty();
    input.focus();
  });

  search.addEventListener("pageHeaderSearch:open", () => update(true));
  search.addEventListener("pageHeaderSearch:close", () => {
    abortPendingRequest();
    combobox.collapse();
  });

  // The search may have been opened before this module was loaded.
  if (document.getElementById("pageHeader")?.classList.contains("searchBarOpen")) {
    update(true);
  }
}
