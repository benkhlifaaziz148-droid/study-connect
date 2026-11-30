import { useEffect, useId, useRef, useState } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import SearchResult, { SECTIONS } from "./SearchResult.jsx";
import { SearchIcon } from "../Icons.jsx";
import { flattenResults, globalSearch, SEARCH_MIN_LENGTH } from "../../api/search.js";
import "./Search.css";

const DEBOUNCE_MS = 250;

/**
 * Search field of the top bar (ARIA combobox): results while typing (groups, resources, students,
 * events), ↑ ↓ to move, Entrée to open, Échap to close, "Ctrl + K" or "/" to focus from anywhere.
 * Entrée without a selected result → full results page /recherche?q=…
 */
export default function GlobalSearch() {
  const navigate = useNavigate();
  const location = useLocation();
  const listId = useId();
  const inputRef = useRef(null);
  const boxRef = useRef(null);
  const [q, setQ] = useState("");
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(false);
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(-1);

  const results = flattenResults(data);
  const trimmed = q.trim();
  const tooShort = trimmed.length < SEARCH_MIN_LENGTH;

  // Search while typing (debounced, previous request cancelled).
  useEffect(() => {
    if (tooShort) {
      setData(null);
      setLoading(false);
      return undefined;
    }
    const controller = new AbortController();
    setLoading(true);
    const timer = setTimeout(() => {
      globalSearch(trimmed, { signal: controller.signal })
        .then((d) => {
          setData(d);
          setActive(-1);
          setLoading(false);
        })
        .catch((err) => {
          if (err?.code !== "ERR_CANCELED") setLoading(false);
        });
    }, DEBOUNCE_MS);
    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [trimmed, tooShort]);

  // Close when the page changes.
  const [lastPath, setLastPath] = useState(location.pathname);
  if (lastPath !== location.pathname) {
    setLastPath(location.pathname);
    setOpen(false);
  }

  // Outside click closes; Ctrl+K or "/" focuses the field.
  useEffect(() => {
    const onClick = (e) => !boxRef.current?.contains(e.target) && setOpen(false);
    const onKey = (e) => {
      const typing = ["INPUT", "TEXTAREA", "SELECT"].includes(document.activeElement?.tagName) || document.activeElement?.isContentEditable;
      if ((e.key === "k" && (e.ctrlKey || e.metaKey)) || (e.key === "/" && !typing)) {
        e.preventDefault();
        inputRef.current?.focus();
        inputRef.current?.select();
      }
    };
    document.addEventListener("mousedown", onClick);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onClick);
      document.removeEventListener("keydown", onKey);
    };
  }, []);

  const go = (to) => {
    setOpen(false);
    inputRef.current?.blur();
    navigate(to);
  };

  const onKeyDown = (e) => {
    if (e.key === "ArrowDown" && results.length) {
      e.preventDefault();
      setOpen(true);
      setActive((i) => (i + 1) % results.length);
    } else if (e.key === "ArrowUp" && results.length) {
      e.preventDefault();
      setActive((i) => (i <= 0 ? results.length - 1 : i - 1));
    } else if (e.key === "Enter") {
      e.preventDefault();
      if (active >= 0 && results[active]) go(results[active].to);
      else if (!tooShort) go(`/recherche?q=${encodeURIComponent(trimmed)}`);
    } else if (e.key === "Escape") {
      setOpen(false);
      inputRef.current?.blur();
    }
  };

  const total = data ? Object.values(data.totaux).reduce((a, b) => a + b, 0) : 0;
  const showPanel = open && !tooShort;

  return (
    <div className="gsearch" ref={boxRef}>
      <label className="shell__search">
        <SearchIcon width={14} height={14} />
        <input
          ref={inputRef}
          type="search"
          role="combobox"
          aria-expanded={showPanel}
          aria-controls={listId}
          aria-autocomplete="list"
          aria-activedescendant={active >= 0 && results[active] ? `${listId}-${results[active].key}` : undefined}
          aria-label="Rechercher un groupe, une ressource, un étudiant ou un événement"
          placeholder="Rechercher un groupe, une ressource, un étudiant"
          value={q}
          maxLength={100}
          onChange={(e) => {
            setQ(e.target.value);
            setOpen(true);
          }}
          onFocus={() => setOpen(true)}
          onKeyDown={onKeyDown}
        />
        {loading ? <span className="spinner-border spinner-border-sm gsearch__spin" aria-hidden="true" /> : <kbd className="gsearch__kbd">Ctrl K</kbd>}
      </label>

      {showPanel && (
        <div className="gsearch__panel">
          <ul id={listId} role="listbox" className="gsearch__list" aria-label="Résultats de recherche">
            {data &&
              Object.keys(SECTIONS).map((section) => {
                const items = results.filter((r) => r.section === section);
                if (items.length === 0) return null;
                return (
                  <li key={section} role="presentation">
                    <div className="gsearch__section" role="presentation">
                      {SECTIONS[section]}
                      {data.totaux[section] > items.length && <span>{data.totaux[section]}</span>}
                    </div>
                    <ul role="group" aria-label={SECTIONS[section]}>
                      {items.map((r) => {
                        const index = results.indexOf(r);
                        return (
                          <li
                            key={r.key}
                            id={`${listId}-${r.key}`}
                            role="option"
                            aria-selected={index === active}
                            className={`sres ${index === active ? "is-active" : ""}`}
                            onMouseEnter={() => setActive(index)}
                            onMouseDown={(e) => e.preventDefault()}
                            onClick={() => go(r.to)}
                          >
                            <SearchResult result={r} query={trimmed} />
                          </li>
                        );
                      })}
                    </ul>
                  </li>
                );
              })}
          </ul>
          {data && total === 0 && !loading && <p className="gsearch__empty">Aucun résultat pour « {trimmed} ».</p>}
          {!data && loading && <p className="gsearch__empty">Recherche…</p>}
          {data && total > 0 && (
            <button type="button" className="gsearch__all" onMouseDown={(e) => e.preventDefault()} onClick={() => go(`/recherche?q=${encodeURIComponent(trimmed)}`)}>
              Voir tous les résultats ({total}) <kbd>Entrée</kbd>
            </button>
          )}
        </div>
      )}
    </div>
  );
}
