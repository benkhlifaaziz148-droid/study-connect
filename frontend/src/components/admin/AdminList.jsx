import { useCallback, useEffect, useState } from "react";
import ConfirmModal from "../ConfirmModal.jsx";
import { SearchIcon, TrashIcon } from "../Icons.jsx";
import { parseApiError } from "../../api/client.js";
import "./Admin.css";

const PAGE_SIZE = 20;

/**
 * Generic administration table: search, extra filters, pagination, delete with confirmation.
 *   fetcher(params, { signal }) → { items, total, page, pages }
 *   columns: [{ key, label, render(item) }]
 *   onDelete(item) → Promise, confirmText(item) → string (omit onDelete for read-only lists)
 *   filters: [{ key, label, options: [[value, label]] }]
 *   actions(item, { reload, replace }) → extra buttons in the last column
 */
export default function AdminList({ title, intro, fetcher, columns, filters = [], onDelete, confirmText, actions, searchPlaceholder = "Rechercher…", reloadKey = 0 }) {
  const [q, setQ] = useState("");
  const [query, setQuery] = useState("");
  const [values, setValues] = useState({});
  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [toDelete, setToDelete] = useState(null);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState("");
  const [tick, setTick] = useState(0);
  const reload = useCallback(() => setTick((t) => t + 1), []);

  // Debounced search.
  useEffect(() => {
    const t = setTimeout(() => {
      setQuery(q.trim());
      setPage(1);
    }, 300);
    return () => clearTimeout(t);
  }, [q]);

  useEffect(() => {
    const controller = new AbortController();
    fetcher({ q: query, page, limit: PAGE_SIZE, ...values }, { signal: controller.signal })
      .then((d) => {
        setData(d);
        setError("");
      })
      .catch((err) => err?.code !== "ERR_CANCELED" && setError(parseApiError(err).message));
    return () => controller.abort();
  }, [fetcher, query, page, values, tick, reloadKey]);

  const replace = (updated) => setData((d) => ({ ...d, items: d.items.map((i) => (i.id === updated.id ? { ...i, ...updated } : i)) }));

  const confirmDelete = async () => {
    setBusy(true);
    try {
      await onDelete(toDelete);
      setNotice("Supprimé.");
      setToDelete(null);
      reload();
    } catch (err) {
      setError(parseApiError(err).message);
      setToDelete(null);
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="adm-list">
      <div className="adm-list__head">
        <div>
          <h2>{title}</h2>
          {intro && <p>{intro}</p>}
        </div>
        {data && (
          <span className="adm-count">
            {data.total} résultat{data.total > 1 ? "s" : ""}
          </span>
        )}
      </div>

      <div className="adm-filters">
        <label className="adm-search">
          <SearchIcon width={14} height={14} />
          <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={searchPlaceholder} aria-label={searchPlaceholder} />
        </label>
        {filters.map((f) => (
          <select
            key={f.key}
            className="form-select adm-select"
            value={values[f.key] ?? ""}
            aria-label={f.label}
            onChange={(e) => {
              setValues((v) => ({ ...v, [f.key]: e.target.value }));
              setPage(1);
            }}
          >
            {f.options.map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </select>
        ))}
      </div>

      {notice && (
        <div className="alert alert-success py-2 alert-dismissible" role="status">
          {notice}
          <button type="button" className="btn-close" aria-label="Fermer" onClick={() => setNotice("")} />
        </div>
      )}
      {error && <div className="alert alert-danger py-2">{error}</div>}

      <div className="adm-table-wrap">
        <table className="adm-table">
          <thead>
            <tr>
              {columns.map((c) => (
                <th key={c.key}>{c.label}</th>
              ))}
              {(onDelete || actions) && <th className="adm-table__actions">Actions</th>}
            </tr>
          </thead>
          <tbody>
            {data === null && !error && (
              <tr>
                <td colSpan={columns.length + 1} className="adm-empty">
                  <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
                  Chargement…
                </td>
              </tr>
            )}
            {data?.items.length === 0 && (
              <tr>
                <td colSpan={columns.length + 1} className="adm-empty">
                  Aucun résultat.
                </td>
              </tr>
            )}
            {data?.items.map((item) => (
              <tr key={item.id}>
                {columns.map((c) => (
                  <td key={c.key} data-label={c.label}>
                    {c.render(item)}
                  </td>
                ))}
                {(onDelete || actions) && (
                  <td className="adm-table__actions">
                    <div className="adm-actions">
                      {actions?.(item, { reload, replace, setNotice, setError })}
                      {onDelete && (
                        <button type="button" className="btn adm-btn adm-btn--danger" onClick={() => setToDelete(item)} title="Supprimer" aria-label="Supprimer">
                          <TrashIcon width={14} height={14} />
                        </button>
                      )}
                    </div>
                  </td>
                )}
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {data && data.pages > 1 && (
        <nav className="adm-pager" aria-label="Pagination">
          <button type="button" className="btn adm-btn" disabled={page <= 1} onClick={() => setPage(page - 1)}>
            ← Précédent
          </button>
          <span>
            Page {data.page} / {data.pages}
          </span>
          <button type="button" className="btn adm-btn" disabled={page >= data.pages} onClick={() => setPage(page + 1)}>
            Suivant →
          </button>
        </nav>
      )}

      {toDelete && (
        <ConfirmModal title="Confirmer la suppression" confirmLabel="Supprimer définitivement" danger busy={busy} onConfirm={confirmDelete} onCancel={() => setToDelete(null)}>
          {confirmText ? confirmText(toDelete) : "Cet élément sera supprimé définitivement."}
        </ConfirmModal>
      )}
    </section>
  );
}
