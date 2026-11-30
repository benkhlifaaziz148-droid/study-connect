import { useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import SearchResult, { SECTIONS } from "../components/search/SearchResult.jsx";
import { SearchIcon } from "../components/Icons.jsx";
import { flattenResults, globalSearch, SEARCH_MIN_LENGTH } from "../api/search.js";
import { parseApiError } from "../api/client.js";
import "../components/search/Search.css";
import "./SearchPage.css";

const LIMIT = 20;

/** /recherche?q=… — all results by section (also the search screen on phones). */
export default function SearchPage() {
  const [params, setParams] = useSearchParams();
  const q = (params.get("q") ?? "").trim();
  const [input, setInput] = useState(q);
  const [section, setSection] = useState("tout");
  const [data, setData] = useState(null);
  const [error, setError] = useState("");

  // The top bar can change ?q= while this page is open.
  const [lastQ, setLastQ] = useState(q);
  if (lastQ !== q) {
    setLastQ(q);
    setInput(q);
  }

  useEffect(() => {
    document.title = q ? `StudyConnect – Recherche « ${q} »` : "StudyConnect – Recherche";
    if (q.length < SEARCH_MIN_LENGTH) {
      setData(null);
      return undefined;
    }
    const controller = new AbortController();
    globalSearch(q, { limit: LIMIT, signal: controller.signal })
      .then((d) => {
        setData(d);
        setError("");
      })
      .catch((err) => err?.code !== "ERR_CANCELED" && setError(parseApiError(err).message));
    return () => controller.abort();
  }, [q]);

  const submit = (e) => {
    e.preventDefault();
    setParams(input.trim() ? { q: input.trim() } : {}, { replace: true });
  };

  const results = flattenResults(data);
  const total = data ? Object.values(data.totaux).reduce((a, b) => a + b, 0) : 0;
  const shown = Object.keys(SECTIONS).filter((s) => section === "tout" || s === section);

  return (
    <div className="spage">
      <h1>Recherche</h1>
      <form className="spage__form" onSubmit={submit} role="search">
        <label className="spage__field">
          <SearchIcon width={16} height={16} />
          <input
            type="search"
            value={input}
            onChange={(e) => setInput(e.target.value)}
            placeholder="Groupe, ressource, étudiant, compétence, événement…"
            aria-label="Rechercher"
            maxLength={100}
            autoFocus={!q}
          />
        </label>
        <button type="submit" className="btn spage__btn">
          Rechercher
        </button>
      </form>

      {q.length > 0 && q.length < SEARCH_MIN_LENGTH && <p className="spage__muted">Tapez au moins {SEARCH_MIN_LENGTH} caractères.</p>}
      {error && <div className="alert alert-danger">{error}</div>}

      {data && (
        <>
          <div className="spage__tabs" role="tablist" aria-label="Sections">
            {[["tout", "Tout", total], ...Object.entries(SECTIONS).map(([k, label]) => [k, label, data.totaux[k]])].map(([key, label, count]) => (
              <button key={key} type="button" role="tab" aria-selected={section === key} className={`spage__tab ${section === key ? "is-active" : ""}`} onClick={() => setSection(key)} disabled={key !== "tout" && count === 0}>
                {label} <span>{count}</span>
              </button>
            ))}
          </div>

          {total === 0 ? (
            <div className="spage__empty">
              <strong>Aucun résultat pour « {data.q} »</strong>
              <p>Essayez un autre mot : nom d’un groupe, titre d’une ressource, prénom, compétence (ex. Symfony)…</p>
            </div>
          ) : (
            shown.map((s) => {
              const items = results.filter((r) => r.section === s);
              if (items.length === 0) return null;
              return (
                <section key={s} className="spage__card" aria-label={SECTIONS[s]}>
                  <h2>
                    {SECTIONS[s]} <span>{data.totaux[s]}</span>
                  </h2>
                  <ul>
                    {items.map((r) => (
                      <li key={r.key}>
                        <Link to={r.to} className="sres">
                          <SearchResult result={r} query={data.q} />
                        </Link>
                      </li>
                    ))}
                  </ul>
                  {data.totaux[s] > items.length && <p className="spage__more">{data.totaux[s] - items.length} autre(s) : précisez la recherche.</p>}
                </section>
              );
            })
          )}
        </>
      )}
    </div>
  );
}
