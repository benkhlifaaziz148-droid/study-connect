import { useEffect, useState } from "react";
import { Link, useNavigate, useSearchParams } from "react-router-dom";
import GroupTile from "../components/groups/GroupTile.jsx";
import { PlusIcon, SearchIcon, UsersIcon } from "../components/Icons.jsx";
import { joinGroup, listGroups } from "../api/groups.js";
import { parseApiError } from "../api/client.js";
import { useCurrentUser } from "../context/currentUser.js";
import { FILIERES } from "../utils/labels.js";
import "./GroupsPage.css";

const STATUTS = [
  { value: "", label: "Tous" },
  { value: "ouvert", label: "Ouverts" },
  { value: "complet", label: "Complets" },
];
const PAGE_SIZE = 9;

/**
 * Groupes de travail: Bootstrap cards + multi-criteria filters (keyword, filière, status, mine).
 * Filters live in the URL (?q=&filiere=&statut=&mine=1&page=2) so a filtered list can be shared.
 */
export default function GroupsPage() {
  const navigate = useNavigate();
  const { refreshMyGroups } = useCurrentUser();
  const [params, setParams] = useSearchParams();
  const q = params.get("q") ?? "";
  const filiere = params.get("filiere") ?? "";
  const statut = params.get("statut") ?? "";
  const mine = params.get("mine") === "1";
  const page = Math.max(1, Number(params.get("page")) || 1);

  const [search, setSearch] = useState(q); // input value, applied to the URL after a short pause
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState(null);
  const [joining, setJoining] = useState(null);
  const [reload, setReload] = useState(0);

  useEffect(() => {
    document.title = "StudyConnect – Groupes";
  }, []);

  // Always start from the browser's CURRENT address bar: React Router renders URL changes
  // in a transition, so the `params` of this render can be outdated while the user is still
  // clicking or typing — reusing it would bring back a filter that was just removed.
  const update = (changes) => {
    const next = new URLSearchParams(window.location.search);
    for (const [k, v] of Object.entries(changes)) {
      if (v === "" || v === false || v === null) next.delete(k);
      else next.set(k, v === true ? "1" : String(v));
    }
    if (!("page" in changes)) next.delete("page"); // a new filter → back to page 1
    setParams(next, { replace: true });
  };

  // Keyword: wait until the user stops typing (300 ms).
  useEffect(() => {
    if (search === q) return undefined;
    const t = setTimeout(() => update({ q: search.trim() }), 300);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search]);

  useEffect(() => {
    const controller = new AbortController();
    listGroups({ q, filiere, statut, mine: mine ? 1 : "", page, limit: PAGE_SIZE }, { signal: controller.signal })
      .then((d) => {
        setData(d);
        setError("");
      })
      .catch((err) => {
        if (err?.code !== "ERR_CANCELED") setError(parseApiError(err).message);
      });
    return () => controller.abort();
  }, [q, filiere, statut, mine, page, reload]);

  const onJoin = async (group) => {
    setJoining(group.id);
    setNotice(null);
    try {
      const updated = await joinGroup(group.id);
      setData((d) => ({ ...d, items: d.items.map((g) => (g.id === group.id ? { ...g, ...updated } : g)) }));
      setNotice({ type: "success", text: `Vous avez rejoint « ${group.nom} ».`, groupId: group.id });
      refreshMyGroups();
    } catch (err) {
      setNotice({ type: "danger", text: parseApiError(err).message });
      setReload((n) => n + 1); // the group may have become full: refresh the list
    } finally {
      setJoining(null);
    }
  };

  const hasFilters = q || filiere || statut || mine;

  return (
    <div className="groups">
      <header className="groups__head">
        <div>
          <h1 className="groups__title">Groupes de travail</h1>
          <p className="groups__lead">Trouvez un groupe pour vos projets et révisions, ou créez le vôtre.</p>
        </div>
        <Link to="/groupes/nouveau" className="btn groups__create">
          <PlusIcon width={14} height={14} />
          Créer un groupe
        </Link>
      </header>

      <section className="groups__filters" aria-label="Filtres">
        <label className="groups__search">
          <SearchIcon width={14} height={14} />
          <input
            type="search"
            placeholder="Nom, description ou tag (ex. PFE, Symfony)…"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            aria-label="Rechercher un groupe"
          />
        </label>

        <select
          className="form-select groups__select"
          value={filiere}
          onChange={(e) => update({ filiere: e.target.value })}
          aria-label="Filière"
        >
          <option value="">Toutes les filières</option>
          {FILIERES.map((f) => (
            <option key={f.value} value={f.value}>
              {f.label}
            </option>
          ))}
        </select>

        <div className="btn-group groups__segment" role="group" aria-label="Statut">
          {STATUTS.map((s) => (
            <button
              key={s.value}
              type="button"
              className={`btn ${statut === s.value ? "is-active" : ""}`}
              aria-pressed={statut === s.value}
              onClick={() => update({ statut: s.value })}
            >
              {s.label}
            </button>
          ))}
        </div>

        <div className="form-check form-switch groups__mine">
          <input
            className="form-check-input"
            type="checkbox"
            role="switch"
            id="filter-mine"
            checked={mine}
            onChange={(e) => update({ mine: e.target.checked })}
          />
          <label className="form-check-label" htmlFor="filter-mine">
            Mes groupes
          </label>
        </div>
      </section>

      {notice && (
        <div className={`alert alert-${notice.type} d-flex justify-content-between align-items-center`} role="status">
          <span>{notice.text}</span>
          {notice.groupId && (
            <button type="button" className="btn btn-sm btn-outline-success" onClick={() => navigate(`/groupes/${notice.groupId}`)}>
              Voir le groupe
            </button>
          )}
        </div>
      )}
      {error && <div className="alert alert-danger">{error}</div>}

      {!data && !error && (
        <p className="text-secondary small" role="status">
          <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
          Chargement des groupes…
        </p>
      )}

      {data && (
        <>
          <p className="groups__count" aria-live="polite">
            {data.total} groupe{data.total > 1 ? "s" : ""}
            {hasFilters && (
              <button
                type="button"
                className="groups__reset"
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
            <div className="groups__empty">
              <span aria-hidden="true">
                <UsersIcon width={22} height={22} />
              </span>
              <strong>{hasFilters ? "Aucun groupe ne correspond à ces filtres." : "Aucun groupe pour le moment."}</strong>
              <p>Lancez le premier : créez un groupe et invitez vos camarades.</p>
              <Link to="/groupes/nouveau" className="btn groups__create">
                <PlusIcon width={14} height={14} />
                Créer un groupe
              </Link>
            </div>
          ) : (
            <div className="row g-3">
              {data.items.map((g) => (
                <div key={g.id} className="col-12 col-md-6 col-xl-4">
                  <GroupTile group={g} onJoin={onJoin} busy={joining === g.id} />
                </div>
              ))}
            </div>
          )}

          {data.pages > 1 && (
            <nav className="groups__pages" aria-label="Pagination">
              <ul className="pagination">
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
        </>
      )}
    </div>
  );
}
