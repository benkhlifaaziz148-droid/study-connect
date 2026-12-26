import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import Avatar from "../../components/profile/Avatar.jsx";
import { adminApi } from "../../api/admin.js";
import { parseApiError } from "../../api/client.js";
import { formatSize } from "../../utils/files.js";
import { filiereLabel, fullName, relativeDate } from "../../utils/labels.js";

const TILES = [
  ["etudiants", "Étudiants", "/admin/etudiants"],
  ["groupes", "Groupes", "/admin/groupes"],
  ["ressources", "Ressources", "/admin/ressources"],
  ["evenementsAVenir", "Événements à venir", "/admin/evenements"],
  ["messages", "Messages", "/admin/messages"],
  ["commentaires", "Commentaires", "/admin/commentaires"],
];

/** /admin — key figures, sign-ups of the last 14 days, students per filière, latest accounts. */
export default function AdminDashboardPage() {
  const [stats, setStats] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    document.title = "StudyConnect – Administration";
    adminApi
      .stats()
      .then(setStats)
      .catch((err) => setError(parseApiError(err).message));
  }, []);

  if (error) return <div className="alert alert-danger">{error}</div>;
  if (!stats) {
    return (
      <p className="text-secondary small" role="status">
        <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
        Chargement…
      </p>
    );
  }

  const t = stats.totaux;
  const maxDay = Math.max(1, ...stats.inscriptionsParJour.map((d) => d.n));
  const filieres = Object.entries(stats.parFiliere).sort((a, b) => b[1] - a[1]);
  const maxFiliere = Math.max(1, ...filieres.map(([, n]) => n));

  return (
    <div className="adm-dash">
      <div className="adm-tiles">
        {TILES.map(([key, label, to]) => (
          <Link key={key} to={to} className="adm-tile">
            <strong>{t[key]}</strong>
            <span>{label}</span>
          </Link>
        ))}
      </div>

      <p className="adm-facts">
        <span>
          <b>{stats.nouveaux7j}</b> inscription{stats.nouveaux7j > 1 ? "s" : ""} en 7 jours
        </span>
        <span>
          <b>{stats.messages7j}</b> message{stats.messages7j > 1 ? "s" : ""} en 7 jours
        </span>
        <span>
          <b>{t.suspendus}</b> compte{t.suspendus > 1 ? "s" : ""} suspendu{t.suspendus > 1 ? "s" : ""}
        </span>
        <span>
          <b>{t.admins}</b> administrateur{t.admins > 1 ? "s" : ""}
        </span>
        <span>
          <b>{t.googleConnectes}</b> Google Agenda connecté{t.googleConnectes > 1 ? "s" : ""}
        </span>
        <span>
          <b>{formatSize(stats.stockageRessources)}</b> de fichiers partagés
        </span>
      </p>

      <div className="adm-grid">
        <section className="adm-card">
          <h2>Inscriptions des 14 derniers jours</h2>
          <div className="adm-bars" role="img" aria-label={`Inscriptions par jour, maximum ${maxDay}`}>
            {stats.inscriptionsParJour.map((d) => {
              const date = new Date(`${d.jour}T12:00:00`);
              return (
                <div key={d.jour} className="adm-bar" title={`${date.toLocaleDateString("fr-FR", { day: "numeric", month: "short" })} : ${d.n}`}>
                  <span className="adm-bar__value">{d.n || ""}</span>
                  <span className="adm-bar__fill" style={{ height: `${(d.n / maxDay) * 100}%` }} />
                  <span className="adm-bar__label">{date.getDate()}</span>
                </div>
              );
            })}
          </div>
        </section>

        <section className="adm-card">
          <h2>Étudiants par filière</h2>
          <ul className="adm-hbars">
            {filieres.map(([f, n]) => (
              <li key={f}>
                <span>{filiereLabel(f)}</span>
                <span className="adm-hbars__track">
                  <span style={{ width: `${(n / maxFiliere) * 100}%` }} />
                </span>
                <b>{n}</b>
              </li>
            ))}
          </ul>
        </section>

        <section className="adm-card">
          <h2>Derniers inscrits</h2>
          <ul className="adm-people">
            {stats.derniersEtudiants.map((e) => (
              <li key={e.id}>
                <Avatar etudiant={e} size={32} />
                <span>
                  <strong>{fullName(e)}</strong>
                  <small>
                    {e.email} · {relativeDate(e.createdAt)}
                  </small>
                </span>
                {e.estAdmin && <em className="adm-pill adm-pill--admin">Admin</em>}
                {e.suspendu && <em className="adm-pill adm-pill--off">Suspendu</em>}
              </li>
            ))}
          </ul>
          <Link to="/admin/etudiants" className="adm-more">
            Gérer les étudiants →
          </Link>
        </section>
      </div>
    </div>
  );
}
