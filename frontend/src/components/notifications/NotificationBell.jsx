import { useEffect, useRef, useState } from "react";
import { Link, useLocation } from "react-router-dom";
import NotificationItem from "./NotificationItem.jsx";
import { BellIcon } from "../Icons.jsx";
import { useNotifications } from "../../context/notifications.js";
import "./Notifications.css";

/** Bell of the top bar: unread badge + panel with the latest notifications. */
export default function NotificationBell() {
  const { items, nonLues, open, markAllRead } = useNotifications();
  const [panelOpen, setPanelOpen] = useState(false);
  const ref = useRef(null);
  const location = useLocation();

  // Close on page change, outside click, Escape.
  const [lastPath, setLastPath] = useState(location.pathname);
  if (lastPath !== location.pathname) {
    setLastPath(location.pathname);
    setPanelOpen(false);
  }
  useEffect(() => {
    if (!panelOpen) return undefined;
    const onClick = (e) => !ref.current?.contains(e.target) && setPanelOpen(false);
    const onKey = (e) => e.key === "Escape" && setPanelOpen(false);
    document.addEventListener("mousedown", onClick);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onClick);
      document.removeEventListener("keydown", onKey);
    };
  }, [panelOpen]);

  const label = nonLues > 0 ? `Notifications, ${nonLues} non lue${nonLues > 1 ? "s" : ""}` : "Notifications";

  return (
    <div className="bell" ref={ref}>
      <button type="button" className="shell__bell" onClick={() => setPanelOpen((v) => !v)} aria-label={label} aria-haspopup="dialog" aria-expanded={panelOpen}>
        <BellIcon width={16} height={16} />
        {nonLues > 0 && <span className="bell__badge">{nonLues > 99 ? "99+" : nonLues}</span>}
      </button>

      {panelOpen && (
        <div className="bell__panel" role="dialog" aria-label="Notifications">
          <div className="bell__head">
            <strong>Notifications</strong>
            {nonLues > 0 && (
              <button type="button" className="bell__link" onClick={markAllRead}>
                Tout marquer comme lu
              </button>
            )}
          </div>
          {items.length === 0 ? (
            <p className="bell__empty">Aucune notification pour le moment.</p>
          ) : (
            <ul className="notif-list bell__list">
              {items.map((n) => (
                <NotificationItem key={n.id} notification={n} onOpen={open} />
              ))}
            </ul>
          )}
          <Link to="/notifications" className="bell__all">
            Voir toutes les notifications
          </Link>
        </div>
      )}
    </div>
  );
}
