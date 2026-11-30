import { useEffect, useState } from "react";
import NotificationItem from "../components/notifications/NotificationItem.jsx";
import { BellIcon } from "../components/Icons.jsx";
import { getNotificationPreferences, listNotifications, updateNotificationPreferences } from "../api/notifications.js";
import { parseApiError } from "../api/client.js";
import { useNotifications } from "../context/notifications.js";
import { CATEGORIES } from "../utils/notifications.js";
import "./NotificationsPage.css";

const PAGE_SIZE = 20;

/** /notifications — full history (all / unread), "load more", delete, and the category preferences. */
export default function NotificationsPage() {
  const { nonLues, live, open, markAllRead, remove, items: latest } = useNotifications();
  const [filter, setFilter] = useState("toutes");
  const [items, setItems] = useState(null);
  const [page, setPage] = useState(1);
  const [pages, setPages] = useState(1);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState("");
  const [prefs, setPrefs] = useState(null);
  const [savingPref, setSavingPref] = useState(null);

  useEffect(() => {
    document.title = "StudyConnect – Notifications";
    getNotificationPreferences()
      .then(setPrefs)
      .catch(() => setPrefs(null));
  }, []);

  // (Re)load page 1 when the filter changes or something new arrives (provider's latest list changed).
  useEffect(() => {
    let active = true;
    listNotifications({ page: 1, limit: PAGE_SIZE, nonLues: filter === "non-lues" })
      .then((d) => {
        if (!active) return;
        setItems(d.items);
        setPage(1);
        setPages(d.pages);
        setError("");
      })
      .catch((err) => active && setError(parseApiError(err).message));
    return () => {
      active = false;
    };
  }, [filter, latest]);

  const loadMore = async () => {
    setLoadingMore(true);
    try {
      const d = await listNotifications({ page: page + 1, limit: PAGE_SIZE, nonLues: filter === "non-lues" });
      setItems((list) => [...list, ...d.items.filter((n) => !list.some((i) => i.id === n.id))]);
      setPage(page + 1);
      setPages(d.pages);
    } catch (err) {
      setError(parseApiError(err).message);
    } finally {
      setLoadingMore(false);
    }
  };

  const togglePref = async (key) => {
    setSavingPref(key);
    try {
      setPrefs(await updateNotificationPreferences({ [key]: !prefs[key] }));
    } catch (err) {
      setError(parseApiError(err).message);
    } finally {
      setSavingPref(null);
    }
  };

  return (
    <div className="npage">
      <header className="npage__head">
        <div>
          <h1>Notifications</h1>
          <p>
            {nonLues > 0 ? `${nonLues} non lue${nonLues > 1 ? "s" : ""}` : "Tout est lu"}
            <span className={`npage__live ${live ? "is-on" : ""}`}>{live ? "En direct" : "Reconnexion…"}</span>
          </p>
        </div>
        {nonLues > 0 && (
          <button type="button" className="btn npage__btn" onClick={markAllRead}>
            Tout marquer comme lu
          </button>
        )}
      </header>

      <div className="npage__grid">
        <section className="npage__card">
          <div className="btn-group npage__segment" role="group" aria-label="Filtre">
            {[
              ["toutes", "Toutes"],
              ["non-lues", "Non lues"],
            ].map(([value, label]) => (
              <button key={value} type="button" className={`btn ${filter === value ? "is-active" : ""}`} aria-pressed={filter === value} onClick={() => setFilter(value)}>
                {label}
              </button>
            ))}
          </div>

          {error && <div className="alert alert-danger mt-3 mb-0">{error}</div>}
          {items === null && !error && (
            <p className="npage__muted" role="status">
              <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
              Chargement…
            </p>
          )}
          {items !== null && items.length === 0 && (
            <div className="npage__empty">
              <span aria-hidden="true">
                <BellIcon width={22} height={22} />
              </span>
              <strong>{filter === "non-lues" ? "Aucune notification non lue" : "Aucune notification"}</strong>
              <p>Messages, groupes, événements et ressources : tout ce qui vous concerne apparaîtra ici.</p>
            </div>
          )}
          {items !== null && items.length > 0 && (
            <ul className="notif-list npage__list">
              {items.map((n) => (
                <NotificationItem
                  key={n.id}
                  notification={n}
                  onOpen={open}
                  onRemove={(id) => {
                    setItems((list) => list.filter((i) => i.id !== id));
                    remove(id);
                  }}
                />
              ))}
            </ul>
          )}
          {items !== null && page < pages && (
            <button type="button" className="btn npage__more" onClick={loadMore} disabled={loadingMore}>
              {loadingMore && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
              Charger plus
            </button>
          )}
        </section>

        <aside className="npage__card npage__prefs" aria-labelledby="prefs-title">
          <h2 id="prefs-title">Me notifier pour</h2>
          {prefs === null ? (
            <p className="npage__muted">Chargement…</p>
          ) : (
            Object.entries(CATEGORIES).map(([key, cat]) => {
              const Icon = cat.icon;
              return (
                <label key={key} className="npage__pref">
                  <span className="npage__pref-icon" style={{ color: cat.color, background: cat.bg }} aria-hidden="true">
                    <Icon width={14} height={14} />
                  </span>
                  <span className="npage__pref-text">
                    <strong>{cat.label}</strong>
                    <small>{cat.hint}</small>
                  </span>
                  <span className="form-check form-switch m-0">
                    <input className="form-check-input" type="checkbox" role="switch" checked={prefs[key]} disabled={savingPref === key} onChange={() => togglePref(key)} />
                  </span>
                </label>
              );
            })
          )}
          <p className="npage__note">Une catégorie désactivée ne crée plus de notification (ni pastille, ni alerte).</p>
        </aside>
      </div>
    </div>
  );
}
