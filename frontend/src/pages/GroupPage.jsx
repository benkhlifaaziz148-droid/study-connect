import { useCallback, useEffect, useState } from "react";
import { Link, useLocation, useNavigate, useParams } from "react-router-dom";
import Avatar from "../components/profile/Avatar.jsx";
import MemberDots from "../components/groups/MemberDots.jsx";
import ConfirmModal from "../components/ConfirmModal.jsx";
import { ArrowLeftIcon, CalendarIcon, FileIcon, MessageIcon, PencilIcon, UsersIcon } from "../components/Icons.jsx";
import { deleteGroup, getGroup, joinGroup, leaveGroup, removeMember, transferAdmin } from "../api/groups.js";
import { parseApiError } from "../api/client.js";
import { useCurrentUser } from "../context/currentUser.js";
import { filiereLabel, fullName, groupColor, groupFiliereLabel, monthYear } from "../utils/labels.js";
import "./GroupPage.css";

const SAVED_MESSAGES = { created: "Groupe créé : vous en êtes l’administrateur.", updated: "Groupe mis à jour." };

/** /groupes/:id — details, Rejoindre / Quitter, members, and the admin area (Voter-protected on the API). */
export default function GroupPage() {
  const { id } = useParams();
  const navigate = useNavigate();
  const { state } = useLocation();
  const { user, refreshMyGroups } = useCurrentUser();

  const [group, setGroup] = useState(null);
  const [loadError, setLoadError] = useState("");
  const [notice, setNotice] = useState(state?.saved ? { type: "success", text: SAVED_MESSAGES[state.saved] } : null);
  const [busy, setBusy] = useState(false);
  const [confirm, setConfirm] = useState(null); // { title, body, label, danger, run }

  useEffect(() => {
    let active = true;
    getGroup(id)
      .then((g) => active && setGroup(g))
      .catch((err) => {
        if (!active) return;
        const { status, message } = parseApiError(err);
        setLoadError(status === 404 ? "Ce groupe n’existe pas ou a été supprimé." : message);
      });
    return () => {
      active = false;
    };
  }, [id]);

  useEffect(() => {
    if (group) document.title = `StudyConnect – ${group.nom}`;
  }, [group]);

  /** Runs an API action that returns the updated group, shows the result, refreshes the sidebar. */
  const act = useCallback(
    async (action, successText) => {
      setBusy(true);
      setNotice(null);
      try {
        const updated = await action();
        if (updated) setGroup(updated);
        setNotice({ type: "success", text: successText });
        refreshMyGroups();
      } catch (err) {
        setNotice({ type: "danger", text: parseApiError(err).message });
      } finally {
        setBusy(false);
        setConfirm(null);
      }
    },
    [refreshMyGroups],
  );

  if (loadError) {
    return (
      <div className="alert alert-warning">
        {loadError} <Link to="/groupes">Voir les groupes</Link>
      </div>
    );
  }
  if (!group) {
    return (
      <p className="text-secondary small" role="status">
        <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
        Chargement du groupe…
      </p>
    );
  }

  const full = group.statut === "complet";

  const askLeave = () =>
    setConfirm({
      title: "Quitter le groupe ?",
      body: `Vous ne ferez plus partie de « ${group.nom} ». Vous pourrez le rejoindre à nouveau s’il reste de la place.`,
      label: "Quitter",
      danger: true,
      run: () => act(() => leaveGroup(group.id), "Vous avez quitté le groupe."),
    });

  const askDelete = () =>
    setConfirm({
      title: "Supprimer le groupe ?",
      body: `« ${group.nom} » et la liste de ses ${group.membres} membre(s) seront supprimés définitivement. Cette action est irréversible.`,
      label: "Supprimer définitivement",
      danger: true,
      run: async () => {
        setBusy(true);
        try {
          await deleteGroup(group.id);
          refreshMyGroups();
          navigate("/groupes", { replace: true });
        } catch (err) {
          setNotice({ type: "danger", text: parseApiError(err).message });
          setBusy(false);
          setConfirm(null);
        }
      },
    });

  const askRemove = (m) =>
    setConfirm({
      title: `Retirer ${fullName(m)} ?`,
      body: `${m.prenom} ne fera plus partie du groupe. Une place se libère.`,
      label: "Retirer du groupe",
      danger: true,
      run: () => act(() => removeMember(group.id, m.id), `${fullName(m)} a été retiré(e) du groupe.`),
    });

  const askTransfer = (m) =>
    setConfirm({
      title: `Nommer ${fullName(m)} administrateur ?`,
      body: `${m.prenom} pourra modifier le groupe, gérer les membres et le supprimer. Vous deviendrez un membre simple.`,
      label: "Transférer le rôle",
      run: () => act(() => transferAdmin(group.id, m.id), `${fullName(m)} est maintenant administrateur.`),
    });

  return (
    <div className="gpage">
      <Link to="/groupes" className="gpage__back">
        <ArrowLeftIcon width={13} height={13} />
        Tous les groupes
      </Link>

      {notice && (
        <div className={`alert alert-${notice.type}`} role="status">
          {notice.text}
        </div>
      )}

      <section className="gpage__hero">
        <span className="gpage__icon" style={{ background: `${groupColor(group.id)}22`, color: groupColor(group.id) }} aria-hidden="true">
          <UsersIcon width={24} height={24} />
        </span>
        <div className="gpage__info">
          <div className="gpage__meta">
            <span className="gpage__filiere">{groupFiliereLabel(group.filiere)}</span>
            <span className={`gpage__status ${full ? "is-full" : ""}`}>
              <i aria-hidden="true" /> {full ? "Complet" : "Ouvert"}
            </span>
          </div>
          <h1 className="gpage__title">{group.nom}</h1>
          {group.description && <p className="gpage__desc">{group.description}</p>}
          {group.tags.length > 0 && (
            <ul className="gpage__tags">
              {group.tags.map((t) => (
                <li key={t}>#{t}</li>
              ))}
            </ul>
          )}
          <p className="gpage__created">
            <CalendarIcon width={13} height={13} />
            Créé en {monthYear(group.createdAt)}
            {group.createur && (
              <>
                {" "}par <Link to={`/etudiants/${group.createur.id}`}>{fullName(group.createur)}</Link>
              </>
            )}
          </p>
        </div>

        <div className="gpage__actions">
          <MemberDots membres={group.membres} quota={group.quota} />
          {!group.estMembre && (
            <button
              type="button"
              className="btn gpage__primary"
              disabled={busy || full}
              onClick={() => act(() => joinGroup(group.id), `Bienvenue dans « ${group.nom} » !`)}
            >
              {busy && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
              {full ? "Groupe complet" : "Rejoindre"}
            </button>
          )}
          {group.estMembre && (
            <div className="gpage__member-links">
              <Link to={`/groupes/${group.id}/discussion`} className="btn gpage__primary">
                <MessageIcon width={14} height={14} />
                Discussion
              </Link>
              <Link to={`/ressources?groupe=${group.id}`} className="btn gpage__secondary">
                <FileIcon width={14} height={14} />
                Ressources
              </Link>
              <Link to={`/evenements?groupe=${group.id}`} className="btn gpage__secondary">
                <CalendarIcon width={14} height={14} />
                Événements
              </Link>
            </div>
          )}
          {group.estMembre && (
            <button type="button" className="btn gpage__secondary" disabled={busy} onClick={askLeave}>
              Quitter le groupe
            </button>
          )}
        </div>
      </section>

      {group.estAdmin && (
        <section className="gpage__admin" aria-label="Espace administrateur">
          <div>
            <strong>Espace administrateur</strong>
            <span>Vous pouvez modifier le groupe, retirer des membres, transférer votre rôle ou supprimer le groupe.</span>
          </div>
          <div className="gpage__admin-actions">
            <Link to={`/groupes/${group.id}/modifier`} className="btn gpage__secondary">
              <PencilIcon width={13} height={13} /> Modifier
            </Link>
            <button type="button" className="btn btn-outline-danger gpage__danger" onClick={askDelete} disabled={busy}>
              Supprimer le groupe
            </button>
          </div>
        </section>
      )}

      <section className="gpage__members">
        <h2>
          Membres <span>{group.membres}/{group.quota}</span>
        </h2>
        <ul>
          {group.membresListe.map((m) => (
            <li key={m.id}>
              <Link to={m.id === user.id ? "/profil" : `/etudiants/${m.id}`} className="gpage__member">
                <Avatar etudiant={m} size={40} />
                <span>
                  <strong>
                    {fullName(m)}
                    {m.id === user.id && <em> (vous)</em>}
                  </strong>
                  <small>
                    {filiereLabel(m.filiere)} {m.annee} · depuis {monthYear(m.joinedAt)}
                  </small>
                </span>
              </Link>
              {m.role === "ADMIN" && <span className="gpage__role">Admin</span>}
              {group.estAdmin && m.role !== "ADMIN" && (
                <span className="gpage__member-actions">
                  <button type="button" className="btn btn-sm btn-light" onClick={() => askTransfer(m)} disabled={busy}>
                    Nommer admin
                  </button>
                  <button type="button" className="btn btn-sm btn-outline-danger" onClick={() => askRemove(m)} disabled={busy}>
                    Retirer
                  </button>
                </span>
              )}
            </li>
          ))}
        </ul>
        {group.membres < group.quota && (
          <p className="gpage__places">
            {group.quota - group.membres} place{group.quota - group.membres > 1 ? "s" : ""} disponible
            {group.quota - group.membres > 1 ? "s" : ""}
          </p>
        )}
      </section>

      {confirm && (
        <ConfirmModal
          title={confirm.title}
          confirmLabel={confirm.label}
          danger={confirm.danger}
          busy={busy}
          onConfirm={confirm.run}
          onCancel={() => setConfirm(null)}
        >
          {confirm.body}
        </ConfirmModal>
      )}
    </div>
  );
}
