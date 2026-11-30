import Avatar from "../profile/Avatar.jsx";
import { relativeDate } from "../../utils/labels.js";
import { category } from "../../utils/notifications.js";
import { CloseIcon } from "../Icons.jsx";
import "./Notifications.css";

/** One notification: actor photo (or category icon), text, time, unread dot. */
export default function NotificationItem({ notification: n, onOpen, onRemove }) {
  const cat = category(n.categorie);
  const Icon = cat.icon;

  return (
    <li className={`notif ${n.lue ? "" : "is-unread"}`}>
      <button type="button" className="notif__main" onClick={() => onOpen(n)}>
        <span className="notif__visual" aria-hidden="true">
          {n.acteur ? (
            <Avatar etudiant={n.acteur} size={36} />
          ) : (
            <span className="notif__icon notif__icon--big" style={{ color: cat.color, background: cat.bg }}>
              <Icon width={16} height={16} />
            </span>
          )}
          {n.acteur && (
            <span className="notif__icon" style={{ color: cat.color, background: cat.bg }}>
              <Icon width={10} height={10} />
            </span>
          )}
        </span>
        <span className="notif__text">
          <span>{n.texte}</span>
          <small>
            {cat.label} · {relativeDate(n.createdAt)}
          </small>
        </span>
        {!n.lue && <span className="notif__dot" aria-label="Non lue" />}
      </button>
      {onRemove && (
        <button type="button" className="notif__remove" onClick={() => onRemove(n.id)} aria-label="Supprimer la notification" title="Supprimer">
          <CloseIcon width={12} height={12} />
        </button>
      )}
    </li>
  );
}
