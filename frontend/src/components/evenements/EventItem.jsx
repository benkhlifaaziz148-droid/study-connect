import { useState } from "react";
import { Link } from "react-router-dom";
import { setParticipation } from "../../api/evenements.js";
import { parseApiError } from "../../api/client.js";
import { eventType, rangeLabel, syncMessage } from "../../utils/evenements.js";
import { CheckIcon, UsersIcon } from "../Icons.jsx";
import "./EventItem.css";

/**
 * One event in a list: date block, type, title, time, place, group, seats, and a
 * "Je participe" button. onChange(updated) after joining / leaving; onNotice(text) for the Google result.
 */
export default function EventItem({ evenement: e, compact = false, onChange, onNotice }) {
  const [busy, setBusy] = useState(false);
  const type = eventType(e.type);
  const start = new Date(e.debut);
  const ended = e.statut === "termine";

  const toggle = async () => {
    setBusy(true);
    try {
      const updated = await setParticipation(e.id, !e.participe);
      onChange?.(updated);
      const msg = !e.participe ? syncMessage(updated.synchronisation) : "";
      if (msg) onNotice?.(msg);
    } catch (err) {
      onNotice?.(parseApiError(err).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <article className={`evitem ${compact ? "evitem--compact" : ""} ${ended ? "is-ended" : ""}`}>
      <div className="evitem__date" style={{ "--c": type.color, "--bg": type.bg }} aria-hidden="true">
        <strong>{start.getDate()}</strong>
        <small>{start.toLocaleDateString("fr-FR", { month: "short" }).replace(".", "")}</small>
      </div>

      <div className="evitem__body">
        <div className="evitem__meta">
          <span className="evitem__type" style={{ "--c": type.color, "--bg": type.bg }}>
            {type.label}
          </span>
          {e.statut === "en_cours" && <span className="evitem__live">En cours</span>}
          {e.dansGoogleAgenda && (
            <span className="evitem__google" title="Dans votre Google Agenda">
              <CheckIcon width={10} height={10} /> Google Agenda
            </span>
          )}
        </div>
        <Link to={`/evenements/${e.id}`} className="evitem__title">
          {e.titre}
        </Link>
        <p className="evitem__when">
          {rangeLabel(e.debut, e.fin)}
          {(e.lieu || e.lienVisio) && <> · {e.lieu ?? "En ligne"}</>}
        </p>
        {!compact && (
          <p className="evitem__where">
            {e.groupe ? (
              <Link to={`/groupes/${e.groupe.id}`}>{e.groupe.nom}</Link>
            ) : (
              <span>Événement public</span>
            )}
            <span className="evitem__seats">
              <UsersIcon width={12} height={12} />
              {e.participants}
              {e.capacite ? ` / ${e.capacite}` : ""} participant{e.participants > 1 ? "s" : ""}
            </span>
          </p>
        )}
      </div>

      {!ended && (
        <button
          type="button"
          className={`btn evitem__btn ${e.participe ? "is-on" : ""}`}
          onClick={toggle}
          disabled={busy || (!e.participe && e.complet)}
          aria-pressed={e.participe}
        >
          {busy && <span className="spinner-border spinner-border-sm me-1" aria-hidden="true" />}
          {e.participe ? "Inscrit" : e.complet ? "Complet" : "Je participe"}
        </button>
      )}
    </article>
  );
}
