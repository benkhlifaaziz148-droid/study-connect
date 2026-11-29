import { Link } from "react-router-dom";
import Avatar from "./Avatar.jsx";
import { CalendarIcon, LockIcon, MailIcon, PencilIcon } from "../Icons.jsx";
import { filiereLabel, fullName, monthYear } from "../../utils/labels.js";
import "./ProfileView.css";

/**
 * A student's profile. `isOwn` adds the edit button and the private email
 * (the public API response never contains the email).
 */
export default function ProfileView({ etudiant, isOwn = false }) {
  return (
    <div className="profile">
      <section className="profile__hero">
        <div className="profile__banner" aria-hidden="true" />
        <div className="profile__identity">
          <Avatar etudiant={etudiant} size={112} ring className="profile__avatar" />
          <div className="profile__names">
            <h1 className="profile__name">{fullName(etudiant)}</h1>
            <div className="profile__badges">
              <span className="profile__badge profile__badge--yellow">{filiereLabel(etudiant.filiere)}</span>
              <span className="profile__badge">{etudiant.annee}</span>
            </div>
            <p className="profile__meta">
              <CalendarIcon width={13} height={13} />
              Membre depuis {monthYear(etudiant.createdAt)}
            </p>
          </div>
          {isOwn && (
            <Link to="/profil/modifier" className="btn profile__edit">
              <PencilIcon width={14} height={14} />
              Modifier mon profil
            </Link>
          )}
        </div>
        {isOwn && etudiant.email && (
          <p className="profile__private">
            <MailIcon width={13} height={13} />
            {etudiant.email}
            <span>
              <LockIcon width={11} height={11} /> visible par vous uniquement
            </span>
          </p>
        )}
      </section>

      <div className="profile__grid">
        <section className="profile__card">
          <h2>À propos</h2>
          {etudiant.biographie ? (
            <p className="profile__bio">{etudiant.biographie}</p>
          ) : (
            <p className="profile__empty">
              {isOwn ? (
                <>
                  Vous n’avez pas encore de biographie. <Link to="/profil/modifier">En écrire une</Link>
                </>
              ) : (
                `${etudiant.prenom} n’a pas encore écrit de biographie.`
              )}
            </p>
          )}
        </section>

        <section className="profile__card">
          <h2>
            Compétences <span className="profile__count">{etudiant.competences.length}</span>
          </h2>
          {etudiant.competences.length > 0 ? (
            <ul className="profile__tags">
              {etudiant.competences.map((c) => (
                <li key={c}>{c}</li>
              ))}
            </ul>
          ) : (
            <p className="profile__empty">
              {isOwn ? (
                <>
                  Ajoutez vos compétences pour être trouvé par les groupes.{" "}
                  <Link to="/profil/modifier">Ajouter</Link>
                </>
              ) : (
                "Aucune compétence indiquée."
              )}
            </p>
          )}
        </section>
      </div>
    </div>
  );
}
