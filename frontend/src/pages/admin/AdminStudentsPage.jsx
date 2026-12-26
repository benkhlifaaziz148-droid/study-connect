import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import AdminList from "../../components/admin/AdminList.jsx";
import Avatar from "../../components/profile/Avatar.jsx";
import ConfirmModal from "../../components/ConfirmModal.jsx";
import { TrashIcon } from "../../components/Icons.jsx";
import { adminApi } from "../../api/admin.js";
import { parseApiError } from "../../api/client.js";
import { useCurrentUser } from "../../context/currentUser.js";
import { FILIERES, filiereLabel, fullName } from "../../utils/labels.js";

const fetchStudents = (params, opts) => adminApi.students(params, opts);
const dateFr = (iso) => new Date(iso).toLocaleDateString("fr-FR", { day: "numeric", month: "short", year: "numeric" });

/** /admin/etudiants — every account: details, suspend / reactivate, administrator role, delete. */
export default function AdminStudentsPage() {
  const { user } = useCurrentUser();
  const [detailId, setDetailId] = useState(null);
  const [confirm, setConfirm] = useState(null); // { kind, item, ctx }
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    document.title = "StudyConnect – Administration · Étudiants";
  }, []);

  const run = async () => {
    const { kind, item, ctx } = confirm;
    setBusy(true);
    try {
      if (kind === "suspend") ctx.replace(await adminApi.suspend(item.id));
      if (kind === "reactivate") ctx.replace(await adminApi.reactivate(item.id));
      if (kind === "promote") ctx.replace(await adminApi.setAdmin(item.id, true));
      if (kind === "demote") ctx.replace(await adminApi.setAdmin(item.id, false));
      if (kind === "delete") {
        const r = await adminApi.deleteStudent(item.id);
        ctx.setNotice(
          `Compte de ${fullName(item)} supprimé.` +
            (r.adminsTransferes ? ` ${r.adminsTransferes} groupe(s) ont un nouvel administrateur.` : "") +
            (r.groupesSupprimes ? ` ${r.groupesSupprimes} groupe(s) sans autre membre supprimé(s).` : ""),
        );
        ctx.reload();
      }
      setConfirm(null);
    } catch (err) {
      ctx.setError(parseApiError(err).message);
      setConfirm(null);
    } finally {
      setBusy(false);
    }
  };

  const TEXTS = {
    suspend: (e) => ({ title: `Suspendre ${fullName(e)} ?`, body: "Le compte ne pourra plus se connecter et sa session actuelle s’arrête immédiatement. Ses contenus restent visibles.", label: "Suspendre", danger: true }),
    reactivate: (e) => ({ title: `Réactiver ${fullName(e)} ?`, body: "Le compte pourra de nouveau se connecter.", label: "Réactiver" }),
    promote: (e) => ({ title: `Nommer ${fullName(e)} administrateur ?`, body: "Ce compte aura accès à toute l’administration (comptes, contenus, annonces).", label: "Nommer administrateur" }),
    demote: (e) => ({ title: `Retirer le rôle d’administrateur à ${fullName(e)} ?`, body: "Ce compte redevient un compte étudiant.", label: "Retirer le rôle", danger: true }),
    delete: (e) => ({
      title: `Supprimer le compte de ${fullName(e)} ?`,
      body: "Suppression définitive. Ses messages, ressources et événements restent (« Ancien membre ») ; dans ses groupes, le membre le plus ancien devient administrateur, et un groupe sans autre membre est supprimé.",
      label: "Supprimer définitivement",
      danger: true,
    }),
  };
  const text = confirm ? TEXTS[confirm.kind](confirm.item) : null;
  const self = (e) => e.id === user.id;

  return (
    <>
      <AdminList
        title="Étudiants"
        intro="Tous les comptes, avec leur email (visible uniquement par l’administration)."
        fetcher={fetchStudents}
        searchPlaceholder="Nom, prénom, email ou compétence…"
        filters={[
          { key: "statut", label: "Statut", options: [["", "Tous les comptes"], ["actifs", "Actifs"], ["suspendus", "Suspendus"], ["admins", "Administrateurs"]] },
          { key: "filiere", label: "Filière", options: [["", "Toutes filières"], ...FILIERES.map((f) => [f.value, f.label])] },
        ]}
        columns={[
          {
            key: "nom",
            label: "Étudiant",
            render: (e) => (
              <button type="button" className="adm-person" onClick={() => setDetailId(e.id)}>
                <Avatar etudiant={e} size={32} />
                <span>
                  <strong>{fullName(e)}</strong>
                  <small>{e.email}</small>
                </span>
              </button>
            ),
          },
          { key: "filiere", label: "Filière", render: (e) => `${e.annee} ${filiereLabel(e.filiere)}` },
          { key: "groupes", label: "Groupes", render: (e) => e.groupes },
          { key: "date", label: "Inscrit le", render: (e) => <span className="adm-nowrap">{dateFr(e.createdAt)}</span> },
          {
            key: "statut",
            label: "Statut",
            render: (e) => (
              <span className="adm-pills">
                {e.estAdmin && <em className="adm-pill adm-pill--admin">Admin</em>}
                {e.suspendu ? <em className="adm-pill adm-pill--off">Suspendu</em> : <em className="adm-pill adm-pill--on">Actif</em>}
              </span>
            ),
          },
        ]}
        actions={(e, ctx) =>
          self(e) ? (
            <small className="adm-self">Vous</small>
          ) : (
            <>
              <button type="button" className="btn adm-btn" onClick={() => setConfirm({ kind: e.suspendu ? "reactivate" : "suspend", item: e, ctx })}>
                {e.suspendu ? "Réactiver" : "Suspendre"}
              </button>
              <button type="button" className="btn adm-btn" onClick={() => setConfirm({ kind: e.estAdmin ? "demote" : "promote", item: e, ctx })}>
                {e.estAdmin ? "Retirer admin" : "Nommer admin"}
              </button>
              <button type="button" className="btn adm-btn adm-btn--danger" onClick={() => setConfirm({ kind: "delete", item: e, ctx })} title="Supprimer le compte" aria-label={`Supprimer le compte de ${fullName(e)}`}>
                <TrashIcon width={14} height={14} />
              </button>
            </>
          )
        }
      />

      {confirm && (
        <ConfirmModal title={text.title} confirmLabel={text.label} danger={text.danger} busy={busy} onConfirm={run} onCancel={() => setConfirm(null)}>
          {text.body}
        </ConfirmModal>
      )}
      {detailId && <StudentDetail id={detailId} onClose={() => setDetailId(null)} />}
    </>
  );
}

/** Side panel with one account's details (groups, activity). */
function StudentDetail({ id, onClose }) {
  const [e, setE] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    adminApi
      .student(id)
      .then(setE)
      .catch((err) => setError(parseApiError(err).message));
    const onKey = (ev) => ev.key === "Escape" && onClose();
    document.addEventListener("keydown", onKey);
    return () => document.removeEventListener("keydown", onKey);
  }, [id, onClose]);

  return (
    <>
      <aside className="adm-drawer" role="dialog" aria-modal="true" aria-label="Détails du compte">
        <button type="button" className="btn-close adm-drawer__close" aria-label="Fermer" onClick={onClose} />
        {error && <div className="alert alert-danger">{error}</div>}
        {!e && !error && <p className="text-secondary small">Chargement…</p>}
        {e && (
          <>
            <div className="adm-drawer__id">
              <Avatar etudiant={e} size={64} />
              <div>
                <h2>{fullName(e)}</h2>
                <p>{e.email}</p>
                <span className="adm-pills">
                  {e.estAdmin && <em className="adm-pill adm-pill--admin">Admin</em>}
                  {e.suspendu ? <em className="adm-pill adm-pill--off">Suspendu le {dateFr(e.suspenduLe)}</em> : <em className="adm-pill adm-pill--on">Actif</em>}
                </span>
              </div>
            </div>
            <dl className="adm-dl">
              <dt>Filière</dt>
              <dd>
                {e.annee} {filiereLabel(e.filiere)}
              </dd>
              <dt>Inscrit le</dt>
              <dd>{dateFr(e.createdAt)}</dd>
              <dt>Google Agenda</dt>
              <dd>{e.googleConnecte ? "Connecté" : "Non connecté"}</dd>
              {e.competences.length > 0 && (
                <>
                  <dt>Compétences</dt>
                  <dd>{e.competences.join(", ")}</dd>
                </>
              )}
            </dl>
            {e.biographie && <p className="adm-bio">{e.biographie}</p>}
            <h3>Activité</h3>
            <ul className="adm-activity">
              <li>
                <b>{e.activite.messages}</b> messages
              </li>
              <li>
                <b>{e.activite.ressources}</b> ressources
              </li>
              <li>
                <b>{e.activite.commentaires}</b> commentaires
              </li>
              <li>
                <b>{e.activite.evenementsOrganises}</b> événements organisés
              </li>
              <li>
                <b>{e.activite.participations}</b> participations
              </li>
            </ul>
            <h3>Groupes ({e.groupesListe.length})</h3>
            {e.groupesListe.length === 0 ? (
              <p className="text-secondary small">Aucun groupe.</p>
            ) : (
              <ul className="adm-groups">
                {e.groupesListe.map((g) => (
                  <li key={g.id}>
                    <Link to={`/groupes/${g.id}`}>{g.nom}</Link>
                    {g.role === "ADMIN" && <em className="adm-pill adm-pill--admin">Admin du groupe</em>}
                  </li>
                ))}
              </ul>
            )}
            <Link to={`/etudiants/${e.id}`} className="adm-more">
              Voir le profil public →
            </Link>
          </>
        )}
      </aside>
      <div className="adm-drawer__backdrop" onClick={onClose} aria-hidden="true" />
    </>
  );
}
