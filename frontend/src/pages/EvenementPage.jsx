import { useEffect, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import Avatar from "../components/profile/Avatar.jsx";
import ConfirmModal from "../components/ConfirmModal.jsx";
import EventFormModal from "../components/evenements/EventFormModal.jsx";
import { CalendarIcon, CheckIcon, ExternalLinkIcon, PencilIcon, TrashIcon, UsersIcon } from "../components/Icons.jsx";
import { deleteEvenement, getEvenement, getGoogleStatus, setParticipation, syncEvenementToGoogle } from "../api/evenements.js";
import { parseApiError } from "../api/client.js";
import { fullName } from "../utils/labels.js";
import { dayLabel, eventType, sameDay, syncMessage, timeLabel } from "../utils/evenements.js";
import "./EvenementPage.css";

/** /evenements/:id — details, "Je participe", Google Agenda status, participants, edit/delete (organizer or group admin). */
export default function EvenementPage() {
  const { id } = useParams();
  const navigate = useNavigate();
  const [e, setE] = useState(null);
  const [loadError, setLoadError] = useState("");
  const [google, setGoogle] = useState(null);
  const [notice, setNotice] = useState(null);
  const [busy, setBusy] = useState(false);
  const [editing, setEditing] = useState(false);
  const [confirm, setConfirm] = useState(null); // "delete" | "leave"

  useEffect(() => {
    let active = true;
    getEvenement(id)
      .then((data) => active && setE(data))
      .catch((err) => {
        if (!active) return;
        const { status, message } = parseApiError(err);
        setLoadError(status === 404 ? "Cet événement n’existe pas ou a été supprimé." : status === 403 ? "Cet événement est réservé aux membres de son groupe." : message);
      });
    getGoogleStatus()
      .then((s) => active && setGoogle(s))
      .catch(() => {});
    return () => {
      active = false;
    };
  }, [id]);

  useEffect(() => {
    if (e) document.title = `StudyConnect – ${e.titre}`;
  }, [e]);

  if (loadError) {
    return (
      <div className="alert alert-warning">
        {loadError} <Link to="/evenements">Voir les événements</Link>
      </div>
    );
  }
  if (!e) {
    return (
      <p className="text-secondary small" role="status">
        <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
        Chargement…
      </p>
    );
  }

  const type = eventType(e.type);
  const start = new Date(e.debut);
  const end = new Date(e.fin);
  const ended = e.statut === "termine";

  const run = async (action, onDone) => {
    setBusy(true);
    setNotice(null);
    try {
      const result = await action();
      onDone?.(result);
    } catch (err) {
      setNotice({ type: "danger", text: parseApiError(err).message });
    } finally {
      setBusy(false);
      setConfirm(null);
    }
  };

  const join = () =>
    run(
      () => setParticipation(e.id, true),
      (updated) => {
        setE(updated);
        const msg = syncMessage(updated.synchronisation);
        setNotice({ type: updated.synchronisation === "erreur" ? "warning" : "success", text: `Vous participez à « ${updated.titre} ». ${msg}`.trim() });
      },
    );

  const leave = () =>
    run(
      () => setParticipation(e.id, false),
      (updated) => {
        setE(updated);
        setNotice({ type: "info", text: e.dansGoogleAgenda ? "Inscription annulée, et retirée de votre Google Agenda." : "Inscription annulée." });
      },
    );

  const retrySync = () =>
    run(
      () => syncEvenementToGoogle(e.id),
      (updated) => {
        setE(updated);
        setNotice({ type: updated.synchronisation === "ajoute" ? "success" : "warning", text: syncMessage(updated.synchronisation) || "Connectez Google Agenda depuis la page Événements." });
      },
    );

  const remove = () => run(() => deleteEvenement(e.id), () => navigate("/evenements", { replace: true }));

  return (
    <div className="evd">
      <Link to="/evenements" className="evd__back">
        ← Événements
      </Link>

      {notice && (
        <div className={`alert alert-${notice.type}`} role="status">
          {notice.text}
        </div>
      )}

      <article className="evd__card">
        <div className="evd__top" style={{ "--c": type.color, "--bg": type.bg }}>
          <div className="evd__date" aria-hidden="true">
            <small>{start.toLocaleDateString("fr-FR", { month: "short" }).replace(".", "")}</small>
            <strong>{start.getDate()}</strong>
          </div>
          <div className="evd__heading">
            <div className="evd__badges">
              <span className="evd__type">{type.label}</span>
              {e.statut === "en_cours" && <span className="evd__live">En cours</span>}
              {ended && <span className="evd__ended">Terminé</span>}
            </div>
            <h1>{e.titre}</h1>
            <p>
              {e.groupe ? (
                <>
                  Groupe <Link to={`/groupes/${e.groupe.id}`}>{e.groupe.nom}</Link>
                </>
              ) : (
                "Événement public"
              )}
              {e.createur && (
                <>
                  {" "}
                  · organisé par <Link to={`/etudiants/${e.createur.id}`}>{fullName(e.createur)}</Link>
                </>
              )}
            </p>
          </div>
          {e.peutModifier && !ended && (
            <div className="evd__tools">
              <button type="button" className="btn evd__icon" onClick={() => setEditing(true)} aria-label="Modifier l’événement" title="Modifier">
                <PencilIcon width={15} height={15} />
              </button>
              <button type="button" className="btn evd__icon evd__icon--danger" onClick={() => setConfirm("delete")} aria-label="Supprimer l’événement" title="Supprimer">
                <TrashIcon width={15} height={15} />
              </button>
            </div>
          )}
        </div>

        <dl className="evd__facts">
          <div>
            <dt>
              <CalendarIcon width={14} height={14} /> Quand
            </dt>
            <dd>
              {sameDay(start, end) ? (
                <>
                  {dayLabel(start)}
                  <br />
                  {timeLabel(e.debut)} – {timeLabel(e.fin)}
                </>
              ) : (
                <>
                  Du {dayLabel(start)}, {timeLabel(e.debut)}
                  <br />
                  au {dayLabel(end)}, {timeLabel(e.fin)}
                </>
              )}
            </dd>
          </div>
          <div>
            <dt>Où</dt>
            <dd>
              {e.lieu ?? (e.lienVisio ? "En ligne" : "Non précisé")}
              {e.lienVisio && (
                <>
                  <br />
                  <a href={e.lienVisio} target="_blank" rel="noopener noreferrer nofollow" className="evd__visio">
                    Rejoindre la visio <ExternalLinkIcon width={12} height={12} />
                  </a>
                </>
              )}
            </dd>
          </div>
          <div>
            <dt>
              <UsersIcon width={14} height={14} /> Places
            </dt>
            <dd>
              {e.participants} participant{e.participants > 1 ? "s" : ""}
              {e.capacite ? ` sur ${e.capacite}` : " (places illimitées)"}
              {e.complet && <span className="evd__full">Complet</span>}
            </dd>
          </div>
        </dl>

        {e.description && <p className="evd__desc">{e.description}</p>}

        {!ended && (
          <div className="evd__actions">
            {e.participe ? (
              <>
                <span className="evd__going">
                  <CheckIcon width={14} height={14} /> Vous participez
                </span>
                {google?.connecte &&
                  (e.dansGoogleAgenda ? (
                    <span className="evd__google is-on">
                      <CheckIcon width={12} height={12} /> Dans votre Google Agenda
                    </span>
                  ) : (
                    <button type="button" className="btn evd__secondary" onClick={retrySync} disabled={busy}>
                      Ajouter à Google Agenda
                    </button>
                  ))}
                <button type="button" className="btn evd__link" onClick={() => setConfirm("leave")} disabled={busy}>
                  Je ne participe plus
                </button>
              </>
            ) : (
              <>
                <button type="button" className="btn evd__primary" onClick={join} disabled={busy || e.complet}>
                  {busy && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
                  {e.complet ? "Complet" : "Je participe"}
                </button>
                {google?.configure && (
                  <small className="evd__hint">
                    {google.connecte ? "L’événement sera ajouté à votre Google Agenda." : <><Link to="/evenements">Connectez Google Agenda</Link> pour le retrouver dans votre calendrier.</>}
                  </small>
                )}
              </>
            )}
          </div>
        )}
      </article>

      <section className="evd__card evd__people">
        <h2>
          Participants <span>{e.participants}</span>
        </h2>
        {e.participantsListe.length === 0 ? (
          <p className="evd__muted">Personne pour le moment.</p>
        ) : (
          <ul>
            {e.participantsListe.map((p) => (
              <li key={p.id}>
                <Link to={`/etudiants/${p.id}`}>
                  <Avatar etudiant={p} size={32} />
                  <span>{fullName(p)}</span>
                  {e.createur?.id === p.id && <small>Organisateur</small>}
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>

      {editing && (
        <EventFormModal
          evenement={e}
          onClose={() => setEditing(false)}
          onSaved={(updated) => {
            setEditing(false);
            setE(updated);
            setNotice({ type: "success", text: "Événement modifié. Les participants qui ont connecté Google Agenda le voient à jour." });
          }}
        />
      )}
      {confirm === "delete" && (
        <ConfirmModal title="Supprimer l’événement ?" confirmLabel="Supprimer" danger busy={busy} onConfirm={remove} onCancel={() => setConfirm(null)}>
          « {e.titre} » sera supprimé pour les {e.participants} participant{e.participants > 1 ? "s" : ""}, et retiré de leur Google Agenda.
        </ConfirmModal>
      )}
      {confirm === "leave" && (
        <ConfirmModal title="Annuler votre inscription ?" confirmLabel="Je ne participe plus" busy={busy} onConfirm={leave} onCancel={() => setConfirm(null)}>
          {e.dansGoogleAgenda ? "L’événement sera aussi retiré de votre Google Agenda." : "Vous pourrez vous réinscrire tant qu’il reste des places."}
        </ConfirmModal>
      )}
    </div>
  );
}
