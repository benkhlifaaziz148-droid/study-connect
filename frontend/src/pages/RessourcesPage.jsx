import { useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import RessourceItem from "../components/ressources/RessourceItem.jsx";
import ShareRessourceModal from "../components/ressources/ShareRessourceModal.jsx";
import { FileIcon, SearchIcon, UploadIcon } from "../components/Icons.jsx";
import { searchRessources } from "../api/ressources.js";
import { parseApiError } from "../api/client.js";
import { useCurrentUser } from "../context/currentUser.js";
import "./RessourcesPage.css";

const TYPES = [
  { value: "", label: "Tout" },
  { value: "DOCUMENT", label: "Documents" },
  { value: "LIEN", label: "Liens" },
];
const PAGE_SIZE = 10;

/**
 * /ressources — search the resources of all my groups (keyword, #tag, type, group), paginated.
 * /ressources?groupe=7 is the resource space of one group. Filters live in the URL.
 */
export default function RessourcesPage() {
  const { myGroups } = useCurrentUser();
  const [params, setParams] = useSearchParams();
  const q = params.get("q") ?? "";
  const tag = params.get("tag") ?? "";
  const type = params.get("type") ?? "";
  const groupe = params.get("groupe") ?? "";
  const page = Math.max(1, Number(params.get("page")) || 1);

  const [search, setSearch] = useState(q);
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [sharing, setSharing] = useState(false);
  const [notice, setNotice] = useState("");
  const [reload, setReload] = useState(0);

  const currentGroup = myGroups.find((g) => String(g.id) === groupe);

  useEffect(() => {
    document.title = `StudyConnect – Ressources${currentGroup ? ` · ${currentGroup.nom}` : ""}`;
  }, [currentGroup]);

  // Built from the browser's current address (see GroupsPage: avoids outdated filters).
  const update = (changes) => {
    const next = new URLSearchParams(window.location.search);
    for (const [k, v] of Object.entries(changes)) {
      if (v === "" || v === null || v === undefined) next.delete(k);
      else next.set(k, String(v));
    }
    if (!("page" in changes)) next.delete("page");
    setParams(next, { replace: true });
  };

  useEffect(() => {
    if (search === q) return undefined;
    const t = setTimeout(() => update({ q: search.trim() }), 300);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search]);

  useEffect(() => {
    const controller = new AbortController();
    searchRessources({ q, tag, type, groupe, page, limit: PAGE_SIZE }, { signal: controller.signal })
      .then((d) => {
        setData(d);
        setError("");
      })
      .catch((err) => {
        if (err?.code !== "ERR_CANCELED") setError(parseApiError(err).message);
      });
    return () => controller.abort();
  }, [q, tag, type, groupe, page, reload]);

  const replaceItem = (updated) =>
    setData((d) => ({ ...d, items: d.items.map((i) => (i.id === updated.id ? updated : i)) }));

  const hasFilters = q || tag || type || groupe;

  return (
    <div className="res">
      <header className="res__head">
        <div>
          {currentGroup && (
            <Link to={`/groupes/${currentGroup.id}`} className="res__back">
              ← {currentGroup.nom}
            </Link>
          )}
          <h1>{currentGroup ? "Ressources du groupe" : "Ressources"}</h1>
          <p>Cours, documents et liens partagés dans {currentGroup ? "ce groupe" : "vos groupes de travail"}.</p>
        </div>
        <button type="button" className="btn res__share" onClick={() => setSharing(true)}>
          <UploadIcon width={14} height={14} />
          Partager une ressource
        </button>
      </header>

      <section className="res__filters" aria-label="Filtres">
        <label className="res__search">
          <SearchIcon width={14} height={14} />
          <input
            type="search"
            placeholder="Titre, description ou tag…"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            aria-label="Rechercher une ressource"
          />
        </label>
        <div className="btn-group res__segment" role="group" aria-label="Type">
          {TYPES.map((t) => (
            <button key={t.value} type="button" className={`btn ${type === t.value ? "is-active" : ""}`} aria-pressed={type === t.value} onClick={() => update({ type: t.value })}>
              {t.label}
            </button>
          ))}
        </div>
        <select className="form-select res__select" value={groupe} onChange={(e) => update({ groupe: e.target.value })} aria-label="Groupe">
          <option value="">Tous mes groupes</option>
          {myGroups.map((g) => (
            <option key={g.id} value={g.id}>
              {g.nom}
            </option>
          ))}
        </select>
        {tag && (
          <button type="button" className="res__chip" onClick={() => update({ tag: "" })} aria-label={`Retirer le filtre #${tag}`}>
            #{tag} ✕
          </button>
        )}
      </section>

      {notice && (
        <div className="alert alert-success" role="status">
          {notice}
        </div>
      )}
      {error && <div className="alert alert-danger">{error}</div>}

      {!data && !error && (
        <p className="text-secondary small" role="status">
          <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
          Chargement…
        </p>
      )}

      {data && (
        <section className="res__card">
          <p className="res__count" aria-live="polite">
            {data.total} ressource{data.total > 1 ? "s" : ""}
            {hasFilters && (
              <button
                type="button"
                onClick={() => {
                  setSearch("");
                  setParams({}, { replace: true });
                }}
              >
                Effacer les filtres
              </button>
            )}
          </p>

          {data.items.length === 0 ? (
            <div className="res__empty">
              <span aria-hidden="true">
                <FileIcon width={22} height={22} />
              </span>
              <strong>{hasFilters ? "Aucune ressource ne correspond." : "Aucune ressource partagée pour le moment."}</strong>
              <p>
                {myGroups.length === 0
                  ? "Rejoignez un groupe pour partager et consulter des ressources."
                  : "Partagez un cours, un corrigé ou un lien utile avec votre groupe."}
              </p>
            </div>
          ) : (
            data.items.map((r) => (
              <RessourceItem key={r.id} ressource={r} onChange={replaceItem} onTag={(t) => update({ tag: t })} showGroup={!groupe} />
            ))
          )}

          {data.pages > 1 && (
            <nav className="res__pages" aria-label="Pagination">
              <ul className="pagination pagination-sm mb-0">
                <li className={`page-item ${page <= 1 ? "disabled" : ""}`}>
                  <button type="button" className="page-link" onClick={() => update({ page: page - 1 })}>
                    Précédent
                  </button>
                </li>
                {Array.from({ length: data.pages }, (_, i) => i + 1).map((p) => (
                  <li key={p} className={`page-item ${p === page ? "active" : ""}`}>
                    <button type="button" className="page-link" onClick={() => update({ page: p })}>
                      {p}
                    </button>
                  </li>
                ))}
                <li className={`page-item ${page >= data.pages ? "disabled" : ""}`}>
                  <button type="button" className="page-link" onClick={() => update({ page: page + 1 })}>
                    Suivant
                  </button>
                </li>
              </ul>
            </nav>
          )}
        </section>
      )}

      {sharing && (
        <ShareRessourceModal
          defaultGroupId={groupe || undefined}
          onClose={() => setSharing(false)}
          onShared={(created) => {
            setSharing(false);
            setNotice(`« ${created.titre} » a été partagé dans ${created.groupe.nom}.`);
            setReload((n) => n + 1);
          }}
        />
      )}
    </div>
  );
}
