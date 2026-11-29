import { useEffect, useState } from "react";
import { Link, useLocation, useParams } from "react-router-dom";
import ProfileView from "../components/profile/ProfileView.jsx";
import { fetchEtudiant } from "../api/auth.js";
import { parseApiError } from "../api/client.js";
import { useCurrentUser } from "../context/currentUser.js";
import { fullName } from "../utils/labels.js";

/**
 * /profil         → my profile (from the current-user context, with email + edit button)
 * /etudiants/:id  → public profile of any member (GET /api/etudiants/{id}, no email)
 */
export default function ProfilePage() {
  const { id } = useParams();
  const { state } = useLocation();
  const { user } = useCurrentUser();
  const isOwn = !id || Number(id) === user.id;

  const [other, setOther] = useState(null);
  const [error, setError] = useState("");
  const [loadedId, setLoadedId] = useState(null);

  // Reset when navigating from one public profile to another.
  if (!isOwn && loadedId !== id) {
    setLoadedId(id);
    setOther(null);
    setError("");
  }

  useEffect(() => {
    if (isOwn) return undefined;
    let active = true;
    fetchEtudiant(id)
      .then((e) => active && setOther(e))
      .catch((err) => {
        if (!active) return;
        const { status, message } = parseApiError(err);
        setError(status === 404 ? "Cet étudiant n’existe pas ou a supprimé son compte." : message);
      });
    return () => {
      active = false;
    };
  }, [id, isOwn]);

  const etudiant = isOwn ? user : other;

  useEffect(() => {
    document.title = `StudyConnect – ${etudiant ? fullName(etudiant) : "Profil"}`;
  }, [etudiant]);

  if (error) {
    return (
      <div className="alert alert-warning">
        {error} <Link to="/accueil">Retour au tableau de bord</Link>
      </div>
    );
  }

  if (!etudiant) {
    return (
      <div role="status" className="text-secondary small">
        <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
        Chargement du profil…
      </div>
    );
  }

  return (
    <>
      {isOwn && state?.saved && (
        <div className="alert alert-success" role="status">
          <strong>Profil mis à jour.</strong> Les autres étudiants voient maintenant vos nouvelles informations.
        </div>
      )}
      <ProfileView etudiant={etudiant} isOwn={isOwn} />
    </>
  );
}
