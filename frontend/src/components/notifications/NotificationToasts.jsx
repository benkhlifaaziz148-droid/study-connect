import { useEffect } from "react";
import Avatar from "../profile/Avatar.jsx";
import { category } from "../../utils/notifications.js";
import { CloseIcon } from "../Icons.jsx";
import "./Notifications.css";

const VISIBLE_MS = 6000;

/** Small cards at the bottom right when a notification arrives in real time (6 s, click to open). */
export default function NotificationToasts({ toasts, onOpen, onClose }) {
  return (
    <div className="ntoasts" aria-live="polite" aria-atomic="false">
      {toasts.map((t) => (
        <Toast key={`${t.id}-${t.compteur}`} toast={t} onOpen={onOpen} onClose={onClose} />
      ))}
    </div>
  );
}

function Toast({ toast: t, onOpen, onClose }) {
  useEffect(() => {
    const timer = setTimeout(() => onClose(t.id), VISIBLE_MS);
    return () => clearTimeout(timer);
  }, [t.id, onClose]);

  const cat = category(t.categorie);
  const Icon = cat.icon;

  return (
    <div className="ntoast" role="status">
      <button type="button" className="ntoast__main" onClick={() => onOpen(t)}>
        {t.acteur ? (
          <Avatar etudiant={t.acteur} size={34} />
        ) : (
          <span className="notif__icon notif__icon--big" style={{ color: cat.color, background: cat.bg }} aria-hidden="true">
            <Icon width={16} height={16} />
          </span>
        )}
        <span>
          <small style={{ color: cat.color }}>{cat.label}</small>
          {t.texte}
        </span>
      </button>
      <button type="button" className="ntoast__close" onClick={() => onClose(t.id)} aria-label="Fermer">
        <CloseIcon width={12} height={12} />
      </button>
    </div>
  );
}
